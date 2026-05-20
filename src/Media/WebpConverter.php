<?php

declare(strict_types=1);

namespace OziCrawler\Media;

use OziCrawler\Settings\Settings;

class WebpConverter
{
    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    public function isAvailable(): bool
    {
        return extension_loaded('imagick') || function_exists('imagewebp');
    }

    /**
     * Convert image to WebP
     *
     * @param string $sourcePath
     * @param string $mimeType
     * @return string|null Path to converted file, or null if failed
     */
    public function convert(string $sourcePath, string $mimeType): ?string
    {
        if (!$this->isAvailable()) {
            return null;
        }

        if ($mimeType === 'image/webp') {
            return $sourcePath;
        }

        // Respect animated gif
        if ($mimeType === 'image/gif' && $this->settings->get('webp_respect_animated_gif', true)) {
            if ($this->isAnimatedGif($sourcePath)) {
                return null;
            }
        }

        $quality = (int) $this->settings->get('webp_quality', 82);
        $outputPath = $sourcePath . '.webp';

        if (extension_loaded('imagick')) {
            try {
                $imagick = new \Imagick($sourcePath);
                
                // Max dimension resize
                $maxDim = (int) $this->settings->get('webp_max_dimension', 1920);
                if ($maxDim > 0) {
                    $width = $imagick->getImageWidth();
                    $height = $imagick->getImageHeight();
                    if ($width > $maxDim || $height > $maxDim) {
                        if ($width > $height) {
                            $imagick->resizeImage($maxDim, 0, \Imagick::FILTER_LANCZOS, 1);
                        } else {
                            $imagick->resizeImage(0, $maxDim, \Imagick::FILTER_LANCZOS, 1);
                        }
                    }
                }

                $imagick->setImageFormat('webp');
                $imagick->setImageCompressionQuality($quality);
                $imagick->writeImage($outputPath);
                $imagick->clear();
                $imagick->destroy();

                return $outputPath;
            } catch (\Exception $e) {
                // Fallback to GD if Imagick fails
            }
        }

        if (function_exists('imagewebp')) {
            $image = null;
            switch ($mimeType) {
                case 'image/jpeg':
                    $image = @imagecreatefromjpeg($sourcePath);
                    break;
                case 'image/png':
                    $image = @imagecreatefrompng($sourcePath);
                    if ($image) {
                        imagepalettetotruecolor($image);
                        imagealphablending($image, true);
                        imagesavealpha($image, true);
                    }
                    break;
                case 'image/gif':
                    $image = @imagecreatefromgif($sourcePath);
                    break;
            }

            if ($image) {
                // GD Resize logic could be added here if needed, 
                // but let's keep it simple for now or use WP's functions if available.
                
                $result = imagewebp($image, $outputPath, $quality);
                imagedestroy($image);
                if ($result) {
                    return $outputPath;
                }
            }
        }

        return null;
    }

    private function isAnimatedGif(string $path): bool
    {
        if (!($fh = @fopen($path, 'rb'))) {
            return false;
        }
        $count = 0;
        // An animated GIF contains multiple "Graphic Control Extension" blocks.
        // We look for the hex sequence 00 21 F9 04
        while (!feof($fh) && $count < 2) {
            $chunk = fread($fh, 1024 * 100); // 100kb chunks
            $count += preg_match_all('#\x00\x21\xF9\x04#', $chunk, $matches);
        }
        fclose($fh);
        return $count > 1;
    }
}
