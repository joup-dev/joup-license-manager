<?php

/**
 * Select private-folder storage near its platform contract.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Storage;

use JOUP\LicenseIssuer\Infrastructure\Storage\Wp\WpPrivateFolder;

/** Resolve publisher file keys without coupling application code to WordPress options. */
abstract class PrivateFolder {
    /** @return self Platform-selected folder configuration. */
    public static function create(): self {
        return match (defined('JOUP_LICENSE_ISSUER_PLATFORM') ? JOUP_LICENSE_ISSUER_PLATFORM : 'wp') {
            'wp' => new WpPrivateFolder(),
            default => throw new \RuntimeException('Unsupported private-folder platform.'),
        };
    }
    /** @return array{path:string,home:?string,writable:?bool,error:string} Saved path and current PHP-account access. */
    abstract public function status(): array;
    /** @param string $path Absolute folder or path relative to the PHP account home. @return void Save a readable, writable folder, creating it if needed. */
    abstract public function save(string $path): void;
    /**
     * @param string $path Absolute local folder to browse; blank uses the saved folder or PHP home.
     * @return array{path:string,parent:?string,folders:list<array{name:string,path:string}>} Readable child folders only, never file contents.
     */
    abstract public function listFolders(string $path = ''): array;
    /**
     * @param string $parent Existing absolute folder receiving one new child.
     * @param string $name One folder name, never a path.
     * @return array Updated parent listing with created_path for selection.
     */
    abstract public function createFolder(string $parent, string $name): array;
    /** @return void Set the uploads-based default only when no folder setting exists. */
    abstract public function initialize(): void;
    /** @param string $pem Validated private PEM. @param bool $sample Whether to use the sample subfolder. @return string New absolute PHP-protected filename. */
    abstract public function writeKey(string $pem, bool $sample = false): string;
    /** @param string $path Newly generated filename whose metadata save failed. @return void Remove only this orphan. */
    abstract public function discardKey(string $path): void;
    /** @param string $file Absolute file or filename relative to the configured private folder. @return string Absolute local filename. */
    abstract public function resolveFile(string $file): string;
}
