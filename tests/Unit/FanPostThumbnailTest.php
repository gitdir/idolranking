<?php

namespace Tests\Unit;

use App\Support\FanPostThumbnail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FanPostThumbnailTest extends TestCase
{
    public function test_generates_one_center_cropped_webp_without_changing_original(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(1000, 800);
        imagefilledrectangle($image, 0, 0, 999, 799, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 100, 0, 899, 799, imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagepng($image);
        $original = ob_get_clean();
        imagedestroy($image);
        Storage::disk('public')->put('fan-posts/example.png', $original);

        $path = 'storage/fan-posts/example.png';
        $this->assertTrue(FanPostThumbnail::generate($path));
        $thumbnailPath = FanPostThumbnail::path($path);
        $this->assertSame('image/webp', getimagesize(Storage::disk('public')->path($thumbnailPath))['mime']);
        $this->assertSame([640, 640], array_slice(getimagesize(Storage::disk('public')->path($thumbnailPath)), 0, 2));
        $this->assertSame(asset('storage/'.$thumbnailPath), FanPostThumbnail::url($path));
        $this->assertSame($original, Storage::disk('public')->get('fan-posts/example.png'));
        $this->assertTrue(FanPostThumbnail::generate($path));
        $this->assertCount(2, Storage::disk('public')->allFiles('fan-posts'));
    }

    public function test_small_and_gif_images_keep_original_as_display_fallback(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(300, 300);
        ob_start();
        imagepng($image);
        $small = ob_get_clean();
        ob_start();
        imagegif($image);
        $gif = ob_get_clean();
        imagedestroy($image);
        Storage::disk('public')->put('fan-posts/small.png', $small);
        Storage::disk('public')->put('fan-posts/animated.gif', $gif);

        $this->assertFalse(FanPostThumbnail::generate('storage/fan-posts/small.png'));
        $this->assertFalse(FanPostThumbnail::generate('storage/fan-posts/animated.gif'));
        $this->assertSame(asset('storage/fan-posts/small.png'), FanPostThumbnail::url('storage/fan-posts/small.png'));
        $this->assertSame(asset('storage/fan-posts/animated.gif'), FanPostThumbnail::url('storage/fan-posts/animated.gif'));
        $this->assertCount(2, Storage::disk('public')->allFiles('fan-posts'));
    }

    public function test_jpeg_exif_orientation_is_applied_before_center_crop(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(800, 1000);
        imagefilledrectangle($image, 0, 0, 399, 999, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 400, 0, 799, 999, imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();
        imagedestroy($image);

        $tiff = 'II'.pack('v', 42).pack('V', 8).pack('v', 1)
            .pack('v', 0x0112).pack('v', 3).pack('V', 1).pack('v', 6)."\0\0".pack('V', 0);
        $exif = "Exif\0\0".$tiff;
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        Storage::disk('public')->put('fan-posts/rotated.jpg', $jpeg);

        $this->assertTrue(FanPostThumbnail::generate('storage/fan-posts/rotated.jpg'));
        $thumbnail = imagecreatefromwebp(Storage::disk('public')->path(FanPostThumbnail::path('storage/fan-posts/rotated.jpg')));
        $top = imagecolorsforindex($thumbnail, imagecolorat($thumbnail, 320, 100));
        $bottom = imagecolorsforindex($thumbnail, imagecolorat($thumbnail, 320, 540));
        $this->assertGreaterThan($top['blue'], $top['red']);
        $this->assertGreaterThan($bottom['red'], $bottom['blue']);
        imagedestroy($thumbnail);
    }

    public function test_png_transparency_is_kept_in_webp_thumbnail(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(800, 800);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        Storage::disk('public')->put('fan-posts/transparent.png', ob_get_clean());
        imagedestroy($image);

        $path = 'storage/fan-posts/transparent.png';
        $this->assertTrue(FanPostThumbnail::generate($path));
        $thumbnail = imagecreatefromwebp(Storage::disk('public')->path(FanPostThumbnail::path($path)));
        $pixel = imagecolorsforindex($thumbnail, imagecolorat($thumbnail, 320, 320));
        $this->assertSame(127, $pixel['alpha']);
        imagedestroy($thumbnail);
    }
}
