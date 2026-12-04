<?php

namespace Workbench\App\Models;

/**
 * An Article as it was before it used the library: it owns its media. Tests
 * store media through it, then point the media at Article to adopt it.
 */
class LegacyArticle extends Article
{
    protected $table = 'articles';

    public function mediaLibraryCollections(): array
    {
        return [];
    }
}
