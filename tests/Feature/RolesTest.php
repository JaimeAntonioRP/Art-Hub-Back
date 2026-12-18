<?php

namespace Tests\Feature;

use App\Filament\Resources\Artworks\Pages\ViewArtwork;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\Artwork;
use App\Models\Role;
use App\Models\User;
use App\Support\Permisos;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Panel único con roles editables: cada rol ve y hace solo lo que permiten sus permisos. */
class RolesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Filament::setCurrentPanel('panel');
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    private function artworkInReview(): Artwork
    {
        $artistUser = User::factory()->create(['role' => User::ROLE_ARTISTA]);
        $artist = $artistUser->artist()->create(['name' => 'Rosa Huamán', 'slug' => 'rosa', 'origin' => 'Cusco', 'status' => 'aprobado']);

        return Artwork::create(['artist_id' => $artist->id, 'title' => 'Apus', 'status' => Artwork::STATUS_EN_REVISION]);
    }

    public function test_the_system_roles_exist_with_the_access_of_the_old_panels(): void
    {
        $this->assertSame(['admin', 'artista', 'comprador'], Role::orderBy('id')->pluck('name')->all());
        $this->assertTrue($this->admin->can(Permisos::ROLES));
        $this->assertTrue(User::factory()->create(['role' => 'artista'])->can(Permisos::OBRAS_PROPIAS));
        $this->assertFalse(User::factory()->create(['role' => 'artista'])->can(Permisos::OBRAS_TODAS));
        $this->assertTrue(User::factory()->create(['role' => 'comprador'])->can(Permisos::SOLICITUDES_PROPIAS));
    }

    public function test_admin_creates_a_reviewer_role_from_the_panel(): void
    {
        $this->actingAs($this->admin)->get('/panel/roles')->assertOk()->assertSee('Administrador');

        Livewire::test(CreateRole::class)
            ->fillForm(['label' => 'Revisor', 'name' => 'revisor', 'permissions' => [Permisos::OBRAS_REVISAR]])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame([Permisos::OBRAS_REVISAR], Role::where('name', 'revisor')->value('permissions'));

        // Aunque llegue algo fuera del catálogo, solo se guardan permisos que existen.
        $role = Role::create(['name' => 'raro', 'label' => 'Raro', 'permissions' => ['inventado', Permisos::CONTENIDO]]);
        $this->assertSame([Permisos::CONTENIDO], $role->fresh()->permissions);
    }

    public function test_a_reviewer_sees_all_artworks_and_reviews_them_but_edits_nothing_else(): void
    {
        Role::create(['name' => 'revisor', 'label' => 'Revisor', 'permissions' => [Permisos::OBRAS_REVISAR]]);
        $reviewer = User::factory()->create(['role' => 'revisor']);
        $artwork = $this->artworkInReview();

        $this->actingAs($reviewer);
        $this->get('/panel')->assertOk()->assertSee('Obras por revisar');
        $this->get('/panel/obras')->assertOk()->assertSee('Apus');
        $this->get("/panel/obras/{$artwork->id}")->assertOk();
        $this->get("/panel/obras/{$artwork->id}/edit")->assertForbidden();
        foreach (['/panel/usuarios', '/panel/roles', '/panel/ventas', '/panel/solicitudes', '/panel/artistas'] as $url) {
            $this->get($url)->assertForbidden();
        }

        Livewire::test(ViewArtwork::class, ['record' => $artwork->id])
            ->callAction(TestAction::make('approve'))
            ->assertHasNoActionErrors();
        $this->assertSame(Artwork::STATUS_APROBADO, $artwork->fresh()->status);
    }

    public function test_removing_a_permission_takes_the_screen_away(): void
    {
        $artist = User::factory()->create(['role' => User::ROLE_ARTISTA]);
        $this->actingAs($artist)->get('/panel/obras')->assertOk();

        Role::where('name', 'artista')->first()->update(['permissions' => [Permisos::PERFIL_ARTISTA]]);

        $this->actingAs($artist->fresh())->get('/panel/obras')->assertForbidden();
        $this->actingAs($artist->fresh())->get('/panel/mi-perfil')->assertOk();
    }

    public function test_a_role_without_permissions_does_not_enter_the_panel(): void
    {
        Role::create(['name' => 'invitado', 'label' => 'Invitado', 'permissions' => []]);

        $this->actingAs(User::factory()->create(['role' => 'invitado']))->get('/panel')->assertForbidden();
    }

    public function test_the_admin_role_keeps_every_permission_and_system_roles_are_not_deleted(): void
    {
        $adminRole = Role::where('name', 'admin')->first();
        $adminRole->update(['permissions' => []]);
        $this->assertTrue($this->admin->fresh()->can(Permisos::ROLES));

        $this->actingAs($this->admin);
        Livewire::test(EditRole::class, ['record' => $adminRole->id])->assertActionHidden(DeleteAction::class);

        $used = Role::create(['name' => 'editor', 'label' => 'Editor', 'permissions' => [Permisos::CONTENIDO]]);
        User::factory()->create(['role' => 'editor']);
        $unused = Role::create(['name' => 'temporal', 'label' => 'Temporal', 'permissions' => [Permisos::CONTENIDO]]);

        Livewire::test(EditRole::class, ['record' => $used->id])->assertActionHidden(DeleteAction::class);
        Livewire::test(EditRole::class, ['record' => $unused->id])->callAction(DeleteAction::class);
        $this->assertModelMissing($unused);

        Livewire::test(ListRoles::class)->assertCanSeeTableRecords(Role::all());
    }

    public function test_new_requests_notify_whoever_can_attend_them(): void
    {
        Role::create(['name' => 'ventas', 'label' => 'Ventas', 'permissions' => [Permisos::SOLICITUDES_TODAS]]);
        $seller = User::factory()->create(['role' => 'ventas']);
        $artist = User::factory()->create(['role' => User::ROLE_ARTISTA]);
        User::factory()->create(['role' => 'ventas', 'is_active' => false]);

        $notified = User::withPermission(Permisos::SOLICITUDES_TODAS)->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$this->admin->id, $seller->id], $notified);
        $this->assertNotContains($artist->id, $notified);
    }
}
