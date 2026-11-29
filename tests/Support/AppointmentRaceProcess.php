<?php

namespace Tests\Support;

use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

final class AppointmentRaceProcess
{
    private InputStream $input;

    private Process $process;

    private string $outputBuffer = '';

    public function __construct(array $connection, array $job)
    {
        $this->input = new InputStream;
        $this->process = new Process(
            [PHP_BINARY, __DIR__.'/appointment-race-worker.php'],
            dirname(__DIR__, 2),
            ['APP_ENV' => 'testing'],
            $this->input,
            20,
        );
        $this->process->start();
        $this->input->write(json_encode(['connection' => $connection, 'job' => $job], JSON_THROW_ON_ERROR)."\n");
    }

    public function send(string $command): void
    {
        $this->input->write($command."\n");
    }

    public function receive(string $expected): array
    {
        $deadline = hrtime(true) + 7_000_000_000;

        do {
            $running = $this->poll();
            $separator = strpos($this->outputBuffer, "\n");

            if ($separator !== false) {
                $event = json_decode(substr($this->outputBuffer, 0, $separator), true, flags: JSON_THROW_ON_ERROR);
                $this->outputBuffer = substr($this->outputBuffer, $separator + 1);

                if (($event['event'] ?? null) !== $expected) {
                    throw new RuntimeException("Expected {$expected}, received ".($event['event'] ?? 'unknown').'.');
                }

                return $event;
            }

            if (! $running) {
                throw new RuntimeException("Process exited while waiting for {$expected}. ".$this->process->getErrorOutput());
            }

            $this->process->checkTimeout();
            usleep(10_000);
        } while (hrtime(true) < $deadline);

        throw new RuntimeException("Timed out while waiting for {$expected}.");
    }

    public function poll(): bool
    {
        $running = $this->process->isRunning();
        $this->outputBuffer .= $this->process->getIncrementalOutput();

        return $running;
    }

    public function stop(): void
    {
        $this->input->close();
        $this->process->stop(0.25);
    }
}
