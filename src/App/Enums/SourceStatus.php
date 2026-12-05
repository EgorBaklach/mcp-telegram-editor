<?php namespace App\Enums;

enum SourceStatus: string
{
    case pending = 'pending';
    case published = 'published';
    case skipped = 'skipped';
}
