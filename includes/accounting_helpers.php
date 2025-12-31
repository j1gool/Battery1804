<?php

use Morilog\Jalali\Jalalian;

function accountingCollectFilters(array $input): array
{
    return [
        'date_from' => trim($input['date_from'] ?? ''),
        'date_to' => trim($input['date_to'] ?? ''),
        'status' => $input['status'] ?? '',
        'payment_method' => $input['payment_method'] ?? '',
        'only_new' => !empty($input['only_new']),
        'include_exported' => !empty($input['include_exported']),
        'accountant_seen' => $input['accountant_seen'] ?? '',
        'search' => trim($input['search'] ?? ''),
    ];
}

function accountingFormatJalali(?string $date): string
{
    if (empty($date)) {
        return '-';
    }

    try {
        $carbon = new DateTime($date);
        return Jalalian::fromDateTime($carbon)->format('Y/m/d');
    } catch (Throwable $e) {
        return $date;
    }
}

