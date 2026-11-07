<?php

namespace Wireprobe\Companion\Console;

use Illuminate\Console\Command;
use Throwable;

/**
 * Explains, from the console, whether this install emits and to whom. A report,
 * not a check: it always exits 0.
 */
final class StatusCommand extends Command
{
    protected $signature = 'wireprobe:status';

    protected $description = 'Explain whether Wireprobe emits its payload here, and to whom';

    public function handle(): int
    {
        try {
            $this->render($this->laravel->make(StatusReport::class));
        } catch (Throwable $e) {
            $this->components->error('Wireprobe could not build its report: '.$e->getMessage());
        }

        return self::SUCCESS;
    }

    private function render(StatusReport $report): void
    {
        $this->newLine();
        $this->components->twoColumnDetail('<fg=green;options=bold>Wireprobe</>');
        foreach ($report->aboutRows() as $label => $value) {
            $this->components->twoColumnDetail($label, $value);
        }
        $this->components->twoColumnDetail('Configuration cached', $report->configCached() ? 'yes' : 'no');

        $this->newLine();
        $this->line('  '.$report->sentence());
        if (($next = $report->nextStep()) !== null) {
            $this->line('  <fg=gray>Next:</> '.$next);
        }

        foreach ($report->warnings() as $warning) {
            $this->newLine();
            $this->components->warn($warning);
        }

        $this->newLine();
        $disabled = $report->bootDisablements();
        if ($disabled === []) {
            $this->line('  Collectors disabled at boot: none.');
        } else {
            $this->line('  Collectors disabled at boot:');
            foreach ($disabled as $collector => $note) {
                $this->line("    - {$collector}: {$note}");
            }
        }

        $this->newLine();
        $this->line('  '.$report->notCollected());

        $this->newLine();
        $this->line('  '.$report->consoleNote());
        $this->line('  It cannot see, per request:');
        foreach ($report->unseen() as $cause) {
            $this->line("    - {$cause}");
        }
        $this->newLine();
    }
}
