<?php

declare(strict_types=1);

namespace App\Support;

final class PrivateStorageReadiness
{
    /** Configuration checks only: never reads documents, creates files or changes links. */
    public function inspect(mixed $disk): array
    {
        $disks = config('filesystems.disks', []);
        $definition = is_string($disk) && is_array($disks) ? ($disks[$disk] ?? null) : null;
        $defined = is_array($definition) && $definition !== [];
        $definition = $defined ? $definition : [];
        $driver = $definition['driver'] ?? null;

        return [
            'disk_defined' => $defined,
            'not_public_disk' => $defined && $disk !== 'public',
            'serving_disabled' => $defined && ($definition['serve'] ?? false) === false,
            'private_visibility' => $defined && ($definition['visibility'] ?? 'private') === 'private'
                && ($definition['directory_visibility'] ?? 'private') === 'private',
            'supported_driver' => in_array($driver, ['local', 's3'], true),
            // Remote bucket policy still needs separate operational verification.
            'root_not_publicly_mapped' => $driver === 's3' || ($driver === 'local' && $this->isolatedRoot($definition['root'] ?? null)),
        ];
    }

    public function passes(array $checks): bool
    {
        return $checks !== [] && ! in_array(false, $checks, true);
    }

    private function isolatedRoot(mixed $root): bool
    {
        $private = $this->canonicalPath($root);
        if ($private === null) {
            return false;
        }

        $publicRoots = [public_path()];
        $publicDisk = config('filesystems.disks.public', []);
        if (is_array($publicDisk) && ($publicDisk['driver'] ?? null) === 'local') {
            $publicRoots[] = $publicDisk['root'] ?? null;
        }
        $links = config('filesystems.links', []);
        if (! is_array($links)) {
            return false;
        }
        foreach ($links as $link => $target) {
            $publicRoots[] = $link;
            $publicRoots[] = $target;
        }

        foreach ($publicRoots as $candidate) {
            $public = $this->canonicalPath($candidate);
            if ($public === null || $private === $public || str_starts_with($private, $public.'/')
                || str_starts_with($public, $private.'/')) {
                return false;
            }
        }

        return true;
    }

    /** Resolve existing ancestors, including symlinks, without requiring or creating a new root. */
    private function canonicalPath(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 4096 || str_contains($value, "\0")) {
            return null;
        }
        $value = str_replace('\\', '/', $value);
        if (str_starts_with($value, '//') || preg_match('~^(?:[A-Za-z]:/|/)~', $value) !== 1
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $value) === 1) {
            return null;
        }
        $value = rtrim($value, '/');
        if ($value === '' || preg_match('~^[A-Za-z]:$~', $value) === 1) {
            return null;
        }
        $tail = [];
        $ancestor = $value;
        for ($depth = 0; $depth < 128; $depth++) {
            if (file_exists($ancestor) || is_link($ancestor)) {
                $resolved = realpath($ancestor);
                if ($resolved === false || ! is_dir($resolved)) {
                    return null;
                }
                $path = rtrim(str_replace('\\', '/', $resolved), '/');
                if ($tail !== []) {
                    $path .= '/'.implode('/', array_reverse($tail));
                }

                return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
            }
            $parent = dirname($ancestor);
            if ($parent === $ancestor) {
                return null;
            }
            $tail[] = basename($ancestor);
            $ancestor = $parent;
        }

        return null;
    }
}
