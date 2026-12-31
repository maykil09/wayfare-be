<?php

namespace App\Modules\Media\Http\Controllers;

use App\Modules\Albums\Models\Album;
use App\Modules\Media\Http\Requests\ListMediaRequest;
use App\Modules\Media\Http\Requests\UploadMediaRequest;
use App\Modules\Media\Http\Resources\MediaItemResource;
use App\Modules\Media\Models\MediaItem;
use App\Modules\Media\Services\MediaService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MediaController extends ApiController
{
    public function __construct(
        private readonly MediaService $mediaService,
    ) {}

    public function index(ListMediaRequest $request, Trip $trip): JsonResponse
    {
        $media = $this->mediaService->list($trip, $request->validated());

        return $this->success(
            MediaItemResource::collection($media->items())->resolve($request),
            'Media retrieved successfully.',
            meta: [
                'current_page' => $media->currentPage(),
                'last_page' => $media->lastPage(),
                'per_page' => $media->perPage(),
                'total' => $media->total(),
            ],
        );
    }

    public function store(UploadMediaRequest $request, Trip $trip, Album $album): JsonResponse
    {
        $media = $this->mediaService->upload($album, $request->user(), $request->file('file'));

        return $this->success((new MediaItemResource($media))->resolve($request), 'Media uploaded successfully.', 201);
    }

    public function show(Request $request, Trip $trip, MediaItem $mediaItem): JsonResponse
    {
        Gate::authorize('participate', $trip);

        return $this->success((new MediaItemResource($mediaItem))->resolve($request), 'Media retrieved successfully.');
    }

    public function destroy(Trip $trip, MediaItem $mediaItem): JsonResponse
    {
        Gate::authorize('delete', $mediaItem);
        $this->mediaService->delete($mediaItem);

        return $this->success(null, 'Media deleted successfully.');
    }
}
