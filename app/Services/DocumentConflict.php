<?php

namespace App\Services;

/** Somebody else saved a newer version while this editor was open. */
class DocumentConflict extends \RuntimeException
{
    public function __construct(public readonly int $currentVersion)
    {
        parent::__construct('A newer version of this document was saved by someone else.');
    }
}
