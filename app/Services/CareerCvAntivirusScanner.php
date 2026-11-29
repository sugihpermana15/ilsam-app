<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class CareerCvAntivirusScanner
{
  /**
   * Scan an uploaded CV with ClamAV.
   *
   * Returns 'clean', 'infected' or 'error'. Every 'error' is logged with the
   * reason, so a missing or misconfigured scanner shows up in laravel.log
   * instead of silently rejecting every application.
   */
  public function scan(string $absoluteFilePath): string
  {
    $command = trim((string) config('career_security.antivirus.command'));
    if ($command === '' || $absoluteFilePath === '') {
      Log::error('Career CV scan: no scanner command or file path configured.');
      return 'error';
    }

    // exec() is often listed in disable_functions on hardened PHP images.
    // Calling it would throw a fatal Error (HTTP 500), so check first.
    if (!function_exists('exec')) {
      Log::error('Career CV scan: exec() is disabled in PHP, the antivirus scanner cannot run.', [
        'command' => $command,
      ]);
      return 'error';
    }

    $output = [];
    $exit = 2;
    exec($command . ' --no-summary ' . escapeshellarg($absoluteFilePath) . ' 2>&1', $output, $exit);

    $result = match ((int) $exit) {
      0 => 'clean',
      1 => 'infected',
      default => 'error',
    };

    if ($result === 'error') {
      Log::error('Career CV scan failed.', [
        'command' => $command,
        'exit_code' => $exit,
        // 126/127 usually mean the scanner is not installed or not executable;
        // 2 usually means ClamAV has no virus database (run freshclam).
        'output' => array_slice($output, -10),
      ]);
    }

    return $result;
  }
}
