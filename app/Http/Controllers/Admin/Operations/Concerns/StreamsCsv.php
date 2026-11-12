<?php

namespace App\Http\Controllers\Admin\Operations\Concerns;

use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streamed CSV downloads with spreadsheet formula injection neutralised.
 */
trait StreamsCsv
{
    /**
     * Stream a CSV file. The producer receives a writer that accepts one row at a time.
     *
     * @param  list<string>  $header
     * @param  Closure(Closure(list<scalar|null>): void): void  $producer
     */
    protected function streamCsv(string $filename, array $header, Closure $producer): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $producer): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header, escape: '\\');

            $producer(function (array $row) use ($out): void {
                fputcsv($out, array_map(fn ($value) => is_string($value) ? $this->safeCell($value) : $value, $row), escape: '\\');
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Prefix values a spreadsheet would evaluate as a formula.
     */
    protected function safeCell(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
