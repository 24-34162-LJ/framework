<?php

/*
 * FILE PURPOSE
 * File   : app/Services/PdfSplitter.php
 * Feature: Shipments
 * Purpose: Cuts page ranges out of a combined PDF with qpdf, a local program. Nothing leaves this server.
 */

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class PdfSplitter
{
    public function pageCount(string $path): int
    {
        return (int) trim($this->run(['--warning-exit-0', '--show-npages', $path]));
    }

    /** Returns a new PDF holding pages $first to $last of $source. The source file is not changed. */
    public function pages(string $source, int $first, int $last): string
    {
        $target = tempnam(sys_get_temp_dir(), 'split');
        try {
            $this->run(['--warning-exit-0', $source, '--pages', '.', $first.'-'.$last, '--', $target]);

            return (string) file_get_contents($target);
        } finally {
            @unlink($target);
        }
    }

    /** @param list<string> $arguments */
    private function run(array $arguments): string
    {
        $result = Process::timeout(60)->run([(string) config('services.qpdf.path', 'qpdf'), ...$arguments]);
        if (! $result->successful()) {
            throw new RuntimeException('qpdf failed: '.trim($result->errorOutput()));
        }

        return $result->output();
    }
}
