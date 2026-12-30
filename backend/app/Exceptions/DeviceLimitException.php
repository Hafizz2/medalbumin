<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Thrown when an account already uses its phone slot (or its browser slot).
 * The app / web app shows the device in that slot and lets the student sign it out (replace_device_id).
 */
class DeviceLimitException extends RuntimeException
{
    public function __construct(private readonly Collection $devices, private readonly int $limit, private readonly string $class = 'mobile')
    {
        parent::__construct($class === 'web'
            ? 'This account is already signed in on another computer.'
            : 'This account is already signed in on another phone.');
    }

    public function devices(): Collection
    {
        return $this->devices;
    }

    public function deviceClass(): string
    {
        return $this->class;
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage().' Sign it out to continue here.',
            'code' => 'DEVICE_LIMIT',
            'class' => $this->class,
            'limit' => $this->limit,
            'devices' => $this->devices->map(fn ($d) => [
                'id' => $d->id,
                'name' => $d->name,
                'platform' => $d->platform,
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
            ])->values(),
        ], 409);
    }
}
