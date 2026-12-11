<?php

declare(strict_types=1);

namespace SchemaDrift\Diff;

enum DifferenceType: string
{
    case MissingTable = 'missing_table';
    case ExtraTable = 'extra_table';
    case MissingColumn = 'missing_column';
    case ExtraColumn = 'extra_column';
    case ColumnChanged = 'column_changed';
    case MissingIndex = 'missing_index';
    case ExtraIndex = 'extra_index';
    case IndexChanged = 'index_changed';

    public function label(): string
    {
        return match ($this) {
            self::MissingTable => 'missing table',
            self::ExtraTable => 'extra table',
            self::MissingColumn => 'missing column',
            self::ExtraColumn => 'extra column',
            self::ColumnChanged => 'changed column',
            self::MissingIndex => 'missing index',
            self::ExtraIndex => 'extra index',
            self::IndexChanged => 'changed index',
        };
    }
}
