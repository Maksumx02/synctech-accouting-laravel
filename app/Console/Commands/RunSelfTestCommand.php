<?php

namespace App\Console\Commands;

use App\Services\SystemSelfTestRunner;
use Illuminate\Console\Command;

class RunSelfTestCommand extends Command
{
    protected $signature = 'synchtech:selftest {--json : Tampilkan hasil mentah dalam format JSON}';

    protected $description = 'Jalankan 16 skenario uji internal (perhitungan & ketentuan konsep) di SQLite in-memory terisolasi.';

    public function handle(SystemSelfTestRunner $runner): int
    {
        $report = $runner->runAll();

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $report['all_passed'] ? self::SUCCESS : self::FAILURE;
        }

        $this->info('SynchTech Solution Accounting — Self-Test Internal (SQLite In-Memory Terisolasi)');
        $this->newLine();

        $rows = array_map(fn (array $c) => [
            $c['code'],
            $c['module'],
            $c['title'],
            $c['passed'] ? 'PASS' : 'FAIL',
            $c['duration_ms'].' ms',
        ], $report['cases']);

        $this->table(['Kode', 'Modul', 'Skenario', 'Status', 'Durasi'], $rows);

        $this->newLine();
        if ($report['all_passed']) {
            $this->info("HASIL: {$report['passed']}/{$report['total_tests']} PASS ({$report['total_duration_ms']} ms) — Semua perhitungan & ketentuan konsep TERPENUHI.");

            return self::SUCCESS;
        }

        $this->error("HASIL: {$report['passed']}/{$report['total_tests']} PASS, {$report['failed']} FAIL ({$report['total_duration_ms']} ms).");

        return self::FAILURE;
    }
}
