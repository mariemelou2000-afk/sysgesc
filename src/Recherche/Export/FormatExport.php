<?php

declare(strict_types=1);

namespace App\Recherche\Export;

enum FormatExport: string
{
    case Csv = 'csv';
    case Excel = 'xlsx';

    public function mime(): string
    {
        return match ($this) {
            self::Csv => 'text/csv; charset=UTF-8',
            self::Excel => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }
}
