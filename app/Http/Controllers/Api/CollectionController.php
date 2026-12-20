<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ArtistCategory;
use Illuminate\Http\JsonResponse;

/** Colecciones de autor del sitio público. Sus obras salen del catálogo: /artworks?category={slug}. */
class CollectionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(ArtistCategory::forSite());
    }
}
