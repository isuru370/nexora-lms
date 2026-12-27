<?php

namespace App\Services\Teachers;

use App\Models\Offering;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Teacher photo and logo uploads, resized with PHP's built-in GD.
 *
 *  photo -> 512 x 512 centre-cropped JPEG
 *  logo  -> fits inside 512 x 512, PNG (keeps transparency)
 *
 * Files live on the "public" disk under teachers/{id}/.
 */
class TeacherMedia
{
    public const PHOTO_SIZE = 512;

    public const LOGO_MAX = 512;

    public function storePhoto(Teacher $teacher, UploadedFile $file): void
    {
        $source = $this->load($file);
        $image = $this->cropSquare($source, self::PHOTO_SIZE);

        $path = $this->save($teacher, 'photo', $image, 'jpg');

        $this->replace($teacher, 'photo_path', $path);
    }

    public function storeLogo(Teacher $teacher, UploadedFile $file): void
    {
        $source = $this->load($file);
        $image = $this->fitInside($source, self::LOGO_MAX);

        $path = $this->save($teacher, 'logo', $image, 'png');

        $this->replace($teacher, 'logo_path', $path);
    }

    public function removePhoto(Teacher $teacher): void
    {
        $this->replace($teacher, 'photo_path', null);
    }

    public function removeLogo(Teacher $teacher): void
    {
        $this->replace($teacher, 'logo_path', null);
    }

    /**
     * Photo of an institute teacher or assistant (512 x 512 JPEG), stored
     * with the site's other files.
     */
    public function storeStaffPhoto(User $user, UploadedFile $file): void
    {
        $image = $this->cropSquare($this->load($file), self::PHOTO_SIZE);
        $path = $this->save($user->teacher()->firstOrFail(), "staff-{$user->getKey()}", $image, 'jpg');

        $this->replaceOn($user, 'photo_path', $path);
    }

    /**
     * Copies a photo the person already has on NexoraLMS (their own site's
     * photo, or their photo on another institute) to this site.
     */
    public function copyStaffPhoto(User $user, string $sourcePath): void
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($sourcePath)) {
            return;
        }

        $site = $user->teacher()->firstOrFail();
        $path = "teachers/{$site->getKey()}/staff-{$user->getKey()}-".Str::lower(Str::random(10)).'.jpg';
        $disk->copy($sourcePath, $path);

        $this->replaceOn($user, 'photo_path', $path);
    }

    public function removeStaffPhoto(User $user): void
    {
        $this->replaceOn($user, 'photo_path', null);
    }

    /**
     * The banner of an institute teacher's page, 1600 x 500 JPEG.
     */
    public function storeStaffCover(User $user, UploadedFile $file): void
    {
        $image = $this->cropTo($this->load($file), 1600, 500);
        $path = $this->save($user->teacher()->firstOrFail(), "staff-{$user->getKey()}-cover", $image, 'jpg');

        $this->replaceOn($user, 'cover_path', $path);
    }

    public function removeStaffCover(User $user): void
    {
        $this->replaceOn($user, 'cover_path', null);
    }

    /**
     * A class picture, 1280 x 720 (16:9) JPEG.
     */
    public function storeCover(Offering $offering, UploadedFile $file): void
    {
        $image = $this->cropTo($this->load($file), 1280, 720);
        $path = $this->save($offering->teacher()->firstOrFail(), "class-{$offering->getKey()}", $image, 'jpg');

        $this->replaceOn($offering, 'cover_path', $path);
    }

    public function removeCover(Offering $offering): void
    {
        $this->replaceOn($offering, 'cover_path', null);
    }

    /**
     * A slide of the students' home page slider: 1600 x 500 JPEG. Returns its path.
     */
    public function storeBannerImage(Teacher $teacher, UploadedFile $file): string
    {
        return $this->save($teacher, 'banner', $this->cropTo($this->load($file), 1600, 500), 'jpg');
    }

    /**
     * An announcement's picture: kept whole, at most 1600 px wide or high.
     */
    public function storeAnnouncementImage(Teacher $teacher, UploadedFile $file): string
    {
        return $this->save($teacher, 'announcement', $this->fitInside($this->load($file), 1600), 'jpg');
    }

    public function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Cover-crop to an exact size, from the middle.
     */
    private function cropTo(\GdImage $source, int $width, int $height): \GdImage
    {
        $sw = imagesx($source);
        $sh = imagesy($source);
        $scale = max($width / $sw, $height / $sh);
        $cw = (int) round($width / $scale);
        $ch = (int) round($height / $scale);

        $target = imagecreatetruecolor($width, $height);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, intdiv($sw - $cw, 2), intdiv($sh - $ch, 2), $width, $height, $cw, $ch);

        return $target;
    }

    private function load(UploadedFile $file): \GdImage
    {
        $contents = file_get_contents($file->getRealPath());
        $image = $contents === false ? false : @imagecreatefromstring($contents);

        if ($image === false) {
            throw new RuntimeException('The uploaded file is not a readable image.');
        }

        return $image;
    }

    private function cropSquare(\GdImage $source, int $size): \GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);

        $target = imagecreatetruecolor($size, $size);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));

        imagecopyresampled(
            $target, $source,
            0, 0,
            intdiv($width - $side, 2), intdiv($height - $side, 2),
            $size, $size,
            $side, $side,
        );

        return $target;
    }

    private function fitInside(\GdImage $source, int $max): \GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $max / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));

        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $target;
    }

    private function save(Teacher $teacher, string $kind, \GdImage $image, string $extension): string
    {
        ob_start();
        $extension === 'png' ? imagepng($image, null, 6) : imagejpeg($image, null, 85);
        $binary = (string) ob_get_clean();

        // A new random name each time, so browsers never show a cached old image.
        $path = "teachers/{$teacher->getKey()}/{$kind}-".Str::lower(Str::random(10)).".{$extension}";
        Storage::disk('public')->put($path, $binary);

        return $path;
    }

    private function replace(Teacher $teacher, string $column, ?string $path): void
    {
        $this->replaceOn($teacher, $column, $path);
    }

    private function replaceOn(Teacher|User|Offering $model, string $column, ?string $path): void
    {
        $old = $model->getAttribute($column);

        $model->forceFill([$column => $path])->save();

        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }
    }
}
