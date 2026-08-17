<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * FineTuningJob - Manages HTR model fine-tuning background jobs.
 */
class FineTuningJob
{
    private string $rootDir;
    private string $logFile;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = $rootDir ?? dirname(__DIR__);
        $this->logFile = $this->rootDir . '/training/fine_tuning.log';
    }

    /**
     * Resolve the Python executable path.
     */
    public function getPythonBinary(): string
    {
        $venvPythonWin = $this->rootDir . '/.venv/Scripts/python.exe';
        $venvPythonLinux = $this->rootDir . '/.venv/bin/python';

        if (file_exists($venvPythonWin)) {
            return escapeshellarg($venvPythonWin);
        }
        if (file_exists($venvPythonLinux)) {
            return escapeshellarg($venvPythonLinux);
        }

        return 'python';
    }

    /**
     * Execute fine-tuning process for a given script type.
     */
    public function runFineTuning(string $scriptType = 'kurrent', int $epochs = 5): array
    {
        $python = $this->getPythonBinary();
        $scriptPath = escapeshellarg($this->rootDir . '/training/train_script_model.py');
        $scriptArg = escapeshellarg($scriptType);

        $cmd = "{$python} {$scriptPath} --script {$scriptArg} --epochs {$epochs}";

        $timestamp = date('Y-m-d H:i:s');
        $logHeader = "[{$timestamp}] Starting fine-tuning for script '{$scriptType}' ({$epochs} epochs)\nCommand: {$cmd}\n";
        file_put_contents($this->logFile, $logHeader, FILE_APPEND);

        $output = [];
        $returnVar = 0;

        exec($cmd . ' 2>&1', $output, $returnVar);

        $rawOutput = implode("\n", $output);
        file_put_contents($this->logFile, $rawOutput . "\n\n", FILE_APPEND);

        // Parse last line for JSON result
        $resultData = null;
        for ($i = count($output) - 1; $i >= 0; $i--) {
            $line = trim($output[$i]);
            if (str_starts_with($line, '{') && str_ends_with($line, '}')) {
                $decoded = json_decode($line, true);
                if (is_array($decoded)) {
                    $resultData = $decoded;
                    break;
                }
            }
        }

        if ($returnVar === 0 && is_array($resultData) && ($resultData['success'] ?? false)) {
            return [
                'success' => true,
                'script' => $scriptType,
                'samples_trained' => $resultData['samples_trained'] ?? 0,
                'checkpoint_dir' => $resultData['checkpoint_dir'] ?? '',
                'raw_log' => $rawOutput,
            ];
        }

        return [
            'success' => false,
            'error' => $resultData['error'] ?? 'Training failed with exit code ' . $returnVar,
            'script' => $scriptType,
            'raw_log' => $rawOutput,
        ];
    }

    /**
     * Get recent fine-tuning log output.
     */
    public function getLogHistory(int $maxLines = 100): string
    {
        if (!file_exists($this->logFile)) {
            return "Keine Trainings-Logs vorhanden.";
        }

        $lines = file($this->logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) {
            return "";
        }

        $recent = array_slice($lines, -$maxLines);
        return implode("\n", $recent);
    }
}
