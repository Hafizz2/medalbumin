<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Support\Audience;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Cards for the Home-screen announcement carousel, newest first within the admin's order. */
class AnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['audience' => Audience::rules()['audience']]);
        $locale = app()->getLocale();

        $cards = Announcement::query()->live($data['audience'] ?? null)->limit(10)->get()->map(fn (Announcement $a) => [
            'id' => $a->id,
            'title' => $a->getTranslation('title', $locale),
            'body' => $a->getTranslation('body', $locale) ?: null,
            'action_label' => $a->getTranslation('action_label', $locale) ?: null,
            'image_url' => $a->imageUrl(),
            'link' => $a->link,
            'tone' => $a->tone,
            'audience' => $a->audience,
        ]);

        return response()->json(['data' => $cards]);
    }
}
