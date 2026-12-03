<?php

/**
 * Store the private folder and report access without emitting filesystem warnings.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Storage\Wp;

use JOUP\LicenseIssuer\Infrastructure\Storage\PrivateFolder;
use JOUP\LicenseIssuer\Infrastructure\Signing\SigningKey;

/** Keep WordPress options at the boundary; resolve relative folders from the PHP account home. */
final class WpPrivateFolder extends PrivateFolder {
    public const OPTION = 'joup_license_private_folder';

    /** @inheritDoc */
    public function status(): array {
        $path = \get_option(self::OPTION, '');
        $path = is_string($path) ? $path : '';
        $error = '';
        $writable = null;
        if ($path !== '') {
            $writable = $this->accessible($path);
            if (!$writable) { $error = 'The folder is missing or PHP cannot read, write or access it.'; }
        }
        return ['path' => $path, 'home' => $this->home(), 'writable' => $writable, 'error' => $error];
    }

    /** @inheritDoc */
    public function save(string $path): void {
        $path = trim($path);
        if ($path !== '') {
            if ($path === '~') { $path = '.'; }
            elseif (str_starts_with($path, '~/')) { $path = substr($path, 2); }
            if (!$this->absolute($path)) {
                $home = $this->home();
                if ($home === null) { throw new \InvalidArgumentException('PHP account home is unavailable. Provide an absolute Private Folder path.'); }
                $path = $home . $path;
            }
            if (str_contains($path, "\0") || strlen($path) > 4096 || str_contains($path, '://') || in_array('..', preg_split('~[\\\\/]~', $path), true)) {
                throw new \InvalidArgumentException('Private Folder must be a local path without parent-directory segments.');
            }
            $error = '';
            set_error_handler(static function(int $level, string $message) use (&$error): bool { $error = $message; return true; });
            try {
                $created = !is_dir($path);
                if ($created && !mkdir($path, 0700, true)) {
                    throw new \InvalidArgumentException('Could not create Private Folder. ' . $error);
                }
                if (!$this->accessible($path)) {
                    throw new \InvalidArgumentException('Private Folder must be readable, writable and accessible to PHP.');
                }
                if ($created) {
                    $this->createIndexes($path);
                }
                $path = realpath($path) ?: $path;
            } finally { restore_error_handler(); }
        }
        if (!\update_option(self::OPTION, $path, false) && \get_option(self::OPTION, '') !== $path) {
            throw new \RuntimeException('Could not save Private Folder.');
        }
    }

    /** @inheritDoc */
    public function listFolders(string $path = ''): array {
        if ($path === '') {
            $status = $this->status();
            $path = is_dir($status['path']) ? $status['path'] : ($status['home'] ?? DIRECTORY_SEPARATOR);
        }
        if (strlen($path) > 4096 || str_contains($path, "\0") || str_contains($path, '://') || !$this->absolute($path)) {
            throw new \InvalidArgumentException('Choose an absolute local folder.');
        }
        set_error_handler(static fn(): bool => true);
        try {
            $resolved = realpath($path);
            if ($resolved === false || !is_dir($resolved) || !is_readable($resolved)) {
                throw new \InvalidArgumentException('This folder is not accessible to PHP.');
            }
            $entries = scandir($resolved);
            if ($entries === false) { throw new \RuntimeException('Could not list this folder.'); }
            $folders = [];
            foreach ($entries as $name) {
                if ($name === '.' || $name === '..') { continue; }
                $child = rtrim($resolved, '/\\') . DIRECTORY_SEPARATOR . $name;
                if (is_dir($child) && is_readable($child)) { $folders[] = ['name' => $name, 'path' => $child]; }
            }
            usort($folders, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
            $parent = dirname($resolved);
            return ['path' => $resolved, 'parent' => $parent === $resolved ? null : $parent, 'folders' => $folders];
        } finally { restore_error_handler(); }
    }

    /** @inheritDoc */
    public function createFolder(string $parent, string $name): array {
        $name = trim($name);
        if ($name === '' || $name === '.' || $name === '..' || strlen($name) > 255
                || preg_match('//u', $name) !== 1 || preg_match('~[\\\\/:\x00-\x1f\x7f]~', $name)) {
            throw new \InvalidArgumentException('Enter one folder name without slashes, colons or control characters.');
        }
        if ($parent === '') { throw new \InvalidArgumentException('Choose the parent folder first.'); }
        $listing = $this->listFolders($parent);
        $path = rtrim($listing['path'], '/\\') . DIRECTORY_SEPARATOR . $name;
        $error = '';
        set_error_handler(static function(int $level, string $message) use (&$error): bool { $error = $message; return true; });
        try {
            if (file_exists($path) || is_link($path)) { throw new \InvalidArgumentException('A file or folder with that name already exists.'); }
            if (!mkdir($path, 0700)) { throw new \RuntimeException('Could not create the folder. ' . $error); }
            $this->createIndexes($path);
        } finally { restore_error_handler(); }
        return $this->listFolders($listing['path']) + ['created_path' => $path];
    }

    /** @inheritDoc */
    public function initialize(): void {
        if (\get_option(self::OPTION, null) === null) {
            $uploads = \wp_upload_dir();
            if (!empty($uploads['error'])) { throw new \RuntimeException('Could not locate the uploads folder.'); }
            $this->save($uploads['basedir'] . '/joup-licenses');
        }
    }

    /** @inheritDoc */
    public function writeKey(string $pem, bool $sample = false): string {
        $status = $this->status();
        if ($status['writable'] !== true) { throw new \RuntimeException('Set an accessible, writable Private Folder before creating keys.'); }
        $directory = $status['path'] . ($sample ? '/sample' : '');
        $error = '';
        set_error_handler(static function(int $level, string $message) use (&$error): bool { $error = $message; return true; });
        $path = null;
        $stream = false;
        try {
            if (!is_dir($directory) && !mkdir($directory, 0700, true)) { throw new \RuntimeException('Could not create the sample folder. ' . $error); }
            $this->createIndexes($directory);
            $path = $directory . '/' . bin2hex(random_bytes(16)) . '.php';
            $mask = umask(0077);
            try { $stream = fopen($path, 'x'); } finally { umask($mask); }
            if ($stream === false) { throw new \RuntimeException('Could not create the private key file. ' . $error); }
            $content = SigningKey::FILE_PREFIX . $pem;
            if (!chmod($path, 0600) || fwrite($stream, $content) !== strlen($content)) { throw new \RuntimeException('Could not secure or write the private key file. ' . $error); }
            return $path;
        } catch (\Throwable $failure) {
            if (is_resource($stream)) { fclose($stream); $stream = false; if ($path !== null) { unlink($path); } }
            throw $failure;
        } finally {
            if (is_resource($stream)) { fclose($stream); }
            restore_error_handler();
        }
    }

    /** @inheritDoc */
    public function discardKey(string $path): void {
        $error = '';
        set_error_handler(static function(int $level, string $message) use (&$error): bool { $error = $message; return true; });
        try {
            if (is_file($path) && !unlink($path)) { throw new \RuntimeException('Could not remove the private key file. ' . $error); }
        } finally { restore_error_handler(); }
    }

    /** @inheritDoc */
    public function resolveFile(string $file): string {
        if ($this->absolute($file)) { return $file; }
        if ($file === '' || str_contains($file, "\0") || str_contains($file, '://') || in_array('..', preg_split('~[\\\\/]~', $file), true)) {
            throw new \InvalidArgumentException('Private Key File must be a local filename without parent-directory segments.');
        }
        $status = $this->status();
        if ($status['path'] === '') { throw new \InvalidArgumentException('Set Private Folder before using a relative Private Key File.'); }
        return rtrim($status['path'], '/\\') . DIRECTORY_SEPARATOR . $file;
    }

    /**
     * @param string $directory Folder receiving blank directory indexes.
     * @return void Create both index formats exclusively, preserving existing files.
     */
    private function createIndexes(string $directory): void {
        foreach (['index.html', 'index.php'] as $name) {
            $path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name;
            if (file_exists($path)) { continue; }
            $stream = fopen($path, 'x');
            if ($stream === false) {
                if (is_file($path)) { continue; }
                throw new \RuntimeException('Could not create the folder index: ' . $name);
            }
            fclose($stream);
        }
    }

    /** @return string|null Existing home of the effective PHP account, with environment fallbacks. */
    private function home(): ?string {
        $candidates = [];
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $account = posix_getpwuid(posix_geteuid());
            $candidates[] = is_array($account) ? ($account['dir'] ?? null) : null;
        }
        $candidates[] = getenv('HOME');
        $candidates[] = getenv('USERPROFILE');
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $this->absolute($candidate) && is_dir($candidate)) {
                return rtrim($candidate, '/\\') . DIRECTORY_SEPARATOR;
            }
        }
        return null;
    }

    /** @param string $path Local path. @return bool Whether PHP has the folder permissions needed to manage key files. */
    private function accessible(string $path): bool {
        clearstatcache(true, $path);
        return is_dir($path) && is_readable($path) && is_writable($path) && (DIRECTORY_SEPARATOR === '\\' || is_executable($path));
    }

    /** @param string $path Local path. @return bool Whether it uses an absolute Unix, Windows drive or UNC form. */
    private function absolute(string $path): bool {
        return preg_match('~^(?:/|[A-Za-z]:[\\\\/]|\\\\\\\\)~', $path) === 1;
    }
}
