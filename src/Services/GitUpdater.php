<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Checks the plugin repository against its configured Git remote and optionally
 * applies safe fast-forward-only updates (`git pull --ff-only`).
 */
final class GitUpdater
{
    public function __construct(
        private readonly string $repoRoot,
        private readonly string $currentVersion = ''
    ) {
    }

    public function isGitAvailable(): bool
    {
        if (!is_dir($this->repoRoot . DIRECTORY_SEPARATOR . '.git')) {
            return false;
        }
        $res = $this->runGit(['--version'], 5);
        return $res['code'] === 0;
    }

    /**
     * Reads current local Git status without contacting the remote.
     *
     * @return array<string, mixed>
     */
    public function localStatus(): array
    {
        if (!$this->isGitAvailable()) {
            return [
                'available' => false,
                'version'   => $this->currentVersion,
                'branch'    => '-',
                'commit'    => '-',
                'dirty'     => false,
                'remote'    => '',
                'error'     => 'Kein Git-Repository oder Git-CLI nicht verfügbar.',
            ];
        }

        $branch = trim($this->runGit(['rev-parse', '--abbrev-ref', 'HEAD'])['stdout']);
        $commit = trim($this->runGit(['rev-parse', '--short', 'HEAD'])['stdout']);
        $remote = trim($this->runGit(['config', '--get', 'remote.origin.url'])['stdout']);
        $dirty  = trim($this->runGit(['status', '--porcelain'])['stdout']) !== '';

        return [
            'available' => true,
            'version'   => $this->currentVersion,
            'branch'    => $branch ?: '-',
            'commit'    => $commit ?: '-',
            'dirty'     => $dirty,
            'remote'    => $remote,
            'error'     => '',
        ];
    }

    /**
     * Fetches the configured remote (`origin`) and compares local HEAD vs remote tracking branch.
     *
     * @return array<string, mixed>
     */
    public function checkForUpdates(): array
    {
        $status = $this->localStatus();
        if (!$status['available']) {
            return array_merge($status, ['success' => false, 'updates_available' => false, 'behind' => 0]);
        }
        if ($status['remote'] === '') {
            return array_merge($status, [
                'success'           => false,
                'updates_available' => false,
                'behind'            => 0,
                'error'             => 'Kein Git-Remote „origin“ konfiguriert.',
            ]);
        }

        $fetch = $this->runGit(['fetch', '--tags', '--prune', 'origin'], 25);
        if ($fetch['code'] !== 0) {
            $err = trim($fetch['stderr'] ?: $fetch['stdout']) ?: 'git fetch fehlgeschlagen';
            HtrLogger::warn($this->repoRoot, 'GitUpdater', 'Update-Prüfung fehlgeschlagen: ' . $err);
            return array_merge($status, [
                'success'           => false,
                'updates_available' => false,
                'behind'            => 0,
                'error'             => $err,
            ]);
        }

        $branch = (string) $status['branch'];
        if ($branch === '' || $branch === '-' || $branch === 'HEAD') {
            return array_merge($status, [
                'success'           => false,
                'updates_available' => false,
                'behind'            => 0,
                'error'             => 'Kein aktiver Branch (Detached HEAD) — automatischer Vergleich übersprungen.',
            ]);
        }
        $target = 'origin/' . $branch;
        $revCheck = $this->runGit(['rev-parse', '--verify', $target]);
        if ($revCheck['code'] !== 0) {
            return array_merge($status, [
                'success'           => false,
                'updates_available' => false,
                'behind'            => 0,
                'error'             => "Remote-Branch {$target} existiert nicht.",
            ]);
        }

        $behind = (int) trim($this->runGit(['rev-list', '--count', 'HEAD..' . $target])['stdout']);
        $ahead  = (int) trim($this->runGit(['rev-list', '--count', $target . '..HEAD'])['stdout']);
        $remoteCommit = trim($this->runGit(['rev-parse', '--short', $target])['stdout']);
        $pendingLog = $behind > 0
            ? array_values(array_filter(array_map('trim', explode("\n", $this->runGit(['log', '--oneline', '-n', '10', 'HEAD..' . $target])['stdout']))))
            : [];

        $latestTag = trim($this->runGit(['describe', '--tags', '--abbrev=0', $target])['stdout']);

        HtrLogger::info($this->repoRoot, 'GitUpdater', 'Update-Prüfung abgeschlossen', [
            'branch' => $branch,
            'behind' => $behind,
            'ahead'  => $ahead,
            'remote' => $remoteCommit,
        ]);

        return array_merge($status, [
            'success'           => true,
            'updates_available' => $behind > 0,
            'behind'            => $behind,
            'ahead'             => $ahead,
            'remote_commit'     => $remoteCommit,
            'latest_tag'        => $latestTag,
            'pending_commits'   => $pendingLog,
            'checked_at'        => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Applies fast-forward-only updates from `origin/<branch>`.
     * Refuses to run when the working tree has local uncommitted changes.
     *
     * @return array{success:bool, message?:string, error?:string, output?:string}
     */
    public function pullFastForward(): array
    {
        $status = $this->localStatus();
        if (!$status['available']) {
            return ['success' => false, 'error' => (string) $status['error']];
        }
        if ($status['remote'] === '') {
            return ['success' => false, 'error' => 'Kein Git-Remote „origin“ konfiguriert.'];
        }
        if ($status['dirty']) {
            return ['success' => false, 'error' => 'Lokale uncommittete Änderungen vorhanden — Update wurde zur Sicherheit abgebrochen.'];
        }

        $branch = (string) $status['branch'];
        if ($branch === '' || $branch === '-' || $branch === 'HEAD') {
            return ['success' => false, 'error' => 'Kein aktiver Branch (Detached HEAD) — Update abgebrochen.'];
        }
        $pull = $this->runGit(['pull', '--ff-only', 'origin', $branch], 45);
        $out = trim($pull['stdout'] . "\n" . $pull['stderr']);
        if ($pull['code'] !== 0) {
            HtrLogger::error($this->repoRoot, 'GitUpdater', 'Update fehlgeschlagen: ' . $out);
            return ['success' => false, 'error' => 'Fast-Forward-Update fehlgeschlagen: ' . mb_substr($out, 0, 300)];
        }

        $newCommit = trim($this->runGit(['rev-parse', '--short', 'HEAD'])['stdout']);
        HtrLogger::info($this->repoRoot, 'GitUpdater', 'Update installiert', ['branch' => $branch, 'commit' => $newCommit]);
        return [
            'success' => true,
            'message' => "Update erfolgreich installiert (Commit {$newCommit}).",
            'output'  => mb_substr($out, 0, 500),
        ];
    }

    /**
     * @param array<int, string> $args
     * @return array{code:int, stdout:string, stderr:string}
     */
    private function runGit(array $args, int $timeout = 15): array
    {
        $cmdParts = ['git', '-C', escapeshellarg($this->repoRoot)];
        foreach ($args as $a) {
            $cmdParts[] = escapeshellarg($a);
        }
        $cmd = implode(' ', $cmdParts);

        $desc = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        // Prevent git from hanging on interactive credential prompts under Apache/web SAPI
        $env = array_merge($_ENV, ['GIT_TERMINAL_PROMPT' => '0']);
        if (DIRECTORY_SEPARATOR === '\\') {
            $env['PATH'] = (string) (getenv('PATH') ?: '');
            $env['SystemRoot'] = (string) (getenv('SystemRoot') ?: 'C:\\Windows');
        }
        $proc = @proc_open($cmd, $desc, $pipes, $this->repoRoot, $env);
        if (!is_resource($proc)) {
            return ['code' => 127, 'stdout' => '', 'stderr' => 'proc_open(git) fehlgeschlagen'];
        }
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], $timeout);
        stream_set_timeout($pipes[2], $timeout);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
    }
}
