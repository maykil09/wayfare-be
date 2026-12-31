<?php

namespace App\Modules\Albums\Http\Controllers;

use App\Modules\Albums\Http\Requests\SaveAlbumRequest;
use App\Modules\Albums\Http\Resources\AlbumResource;
use App\Modules\Albums\Models\Album;
use App\Modules\Albums\Services\AlbumService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AlbumController extends ApiController
{
    public function __construct(
        private readonly AlbumService $albumService,
    ) {}

    public function index(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('participate', $trip);

        return $this->success(
            AlbumResource::collection($this->albumService->list($trip))->resolve($request),
            'Albums retrieved successfully.',
        );
    }

    public function store(SaveAlbumRequest $request, Trip $trip): JsonResponse
    {
        $album = $this->albumService->create($trip, $request->user(), $request->validated());

        return $this->success((new AlbumResource($album))->resolve($request), 'Album created successfully.', 201);
    }

    public function update(SaveAlbumRequest $request, Trip $trip, Album $album): JsonResponse
    {
        $album = $this->albumService->update($album, $request->validated());

        return $this->success((new AlbumResource($album))->resolve($request), 'Album updated successfully.');
    }

    public function destroy(Request $request, Trip $trip, Album $album): JsonResponse
    {
        Gate::authorize('manage', $album);
        $this->albumService->delete($album, $request->user());

        return $this->success(null, 'Album deleted successfully.');
    }
}
