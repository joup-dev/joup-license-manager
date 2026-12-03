<?php

/**
 * Validate folder-picker input before requesting a directory-only listing.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action;

use JOUP\LicenseIssuer\Infrastructure\Storage\PrivateFolder;

/** Share the folder-picker action without WordPress transport dependencies. */
final class PrivateFolderAction {
    /**
     * @param mixed $path Submitted absolute folder or blank for the initial folder.
     * @return array Directory metadata, never keys or file contents.
     */
    public function listFolders(mixed $path): array {
        if (!is_string($path)) { throw new \InvalidArgumentException('Provide a folder path.'); }
        return PrivateFolder::create()->listFolders($path);
    }
    /**
     * @param mixed $path Existing absolute parent path.
     * @param mixed $name A single child folder name.
     * @return array Updated parent listing and created path, without changing the saved Private Folder.
     */
    public function createFolder(mixed $path, mixed $name): array {
        if (!is_string($path) || !is_string($name)) { throw new \InvalidArgumentException('Provide a parent folder and a folder name.'); }
        return PrivateFolder::create()->createFolder($path, $name);
    }

    /**
     * @param mixed $path Absolute folder explicitly selected by the administrator.
     * @return array Saved folder and validated PHP-account access status.
     */
    public function selectFolder(mixed $path): array {
        if (!is_string($path) || $path === '') { throw new \InvalidArgumentException('Select a folder.'); }
        $folder = PrivateFolder::create();
        $listing = $folder->listFolders($path);
        $folder->save($listing['path']);
        return $folder->status();
    }

}
