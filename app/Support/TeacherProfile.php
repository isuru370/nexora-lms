<?php

namespace App\Support;

use App\Models\User;
use App\Services\Teachers\TeacherMedia;
use Illuminate\Http\Request;

/**
 * The public-page fields of an institute teacher, edited by the admin
 * (Teachers & staff) or by the teacher (My profile).
 */
final class TeacherProfile
{
    public const FIELDS = ['qualifications', 'about', 'youtube_url', 'facebook_url'];

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'qualifications' => ['nullable', 'string', 'max:200'],
            'about' => ['nullable', 'string', 'max:1500'],
            'youtube_url' => ['nullable', 'url:https', 'max:255', 'regex:#^https://(www\.|m\.)?(youtube\.com|youtu\.be)/#i'],
            'facebook_url' => ['nullable', 'url:https', 'max:255', 'regex:#^https://(www\.|m\.|web\.)?(facebook\.com|fb\.com)/#i'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=800,min_height=200'],
            'remove_cover' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'youtube_url.regex' => __('Paste a YouTube link (youtube.com or youtu.be).'),
            'facebook_url.regex' => __('Paste a Facebook link (facebook.com).'),
            'cover.dimensions' => __('The banner must be at least 800 × 200 pixels (1600 × 500 is best).'),
        ];
    }

    /**
     * Saves the fields that came in, and the banner.
     */
    public static function save(User $user, Request $request, array $validated, TeacherMedia $media): void
    {
        $user->update(collect($validated)->only(self::FIELDS)->all());

        if ($request->hasFile('cover')) {
            $media->storeStaffCover($user, $request->file('cover'));
        } elseif ($request->boolean('remove_cover')) {
            $media->removeStaffCover($user);
        }
    }
}
