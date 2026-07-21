<?php

namespace App\Services;

use App\Models\Ticket;
use Illuminate\Support\Facades\Http;

class GithubBranchService
{
    /** @var array<string, array{merged: bool|null, ahead_by: int|null, behind_by: int|null}> */
    private array $mergeStatusCache = [];

    /** @return array{synced: int, synced_at: \Illuminate\Support\Carbon} */
    public function sync(): array
    {
        $now = now();
        $defaultBranch = config('app.github_default_branch', 'master');
        $allBranches = $this->fetchAllBranches();
        $updated = 0;

        Ticket::query()
            ->select(['id', 'ticket_number'])
            ->orderBy('id')
            ->chunkById(100, function ($tickets) use ($allBranches, $defaultBranch, &$updated) {
                foreach ($tickets as $ticket) {
                    $ticket->update([
                        'github_branches' => $this->matchBranches($ticket->ticket_number, $allBranches, $defaultBranch),
                    ]);
                    $updated++;
                }
            });

        return [
            'synced'    => $updated,
            'synced_at' => $now,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function matchBranches(string $ticketNumber, array $allBranches, ?string $defaultBranch = null): array
    {
        $ticketNumber = trim($ticketNumber);
        if ($ticketNumber === '') {
            return [];
        }

        $defaultBranch ??= config('app.github_default_branch', 'master');
        $ticketPattern = preg_quote($ticketNumber, '/');
        $matched = [];

        foreach ($allBranches as $branch) {
            $name = $branch['name'] ?? null;
            if (!$name || !preg_match("/{$ticketPattern}/i", $name)) {
                continue;
            }

            $isDefault = $name === $defaultBranch;
            $status = $isDefault
                ? ['merged' => true, 'ahead_by' => 0, 'behind_by' => 0]
                : $this->mergeStatusFor($name, $defaultBranch);

            $matched[] = [
                'name'       => $name,
                'is_default' => $isDefault,
                'sha'        => $branch['commit']['sha'] ?? null,
                'merged'     => $status['merged'],
                'ahead_by'   => $status['ahead_by'],
                'behind_by'  => $status['behind_by'],
            ];
        }

        return $matched;
    }

    /**
     * Determine whether a branch has been pulled into the default branch.
     * "merged" means the branch has no commits that aren't already in the
     * default branch (ahead_by === 0). Results are memoised per branch so a
     * branch shared across tickets is only fetched once. A null merged value
     * means the status could not be determined (e.g. compare API failure).
     *
     * @return array{merged: bool|null, ahead_by: int|null, behind_by: int|null}
     */
    private function mergeStatusFor(string $branch, string $defaultBranch): array
    {
        if (array_key_exists($branch, $this->mergeStatusCache)) {
            return $this->mergeStatusCache[$branch];
        }

        $unknown = ['merged' => null, 'ahead_by' => null, 'behind_by' => null];

        try {
            $owner = config('app.github_owner');
            $repo = config('app.github_repo');
            $base = rawurlencode($defaultBranch);
            $head = rawurlencode($branch);
            $compare = $this->githubFetch("/repos/{$owner}/{$repo}/compare/{$base}...{$head}");

            if (!is_array($compare) || !array_key_exists('ahead_by', $compare)) {
                return $this->mergeStatusCache[$branch] = $unknown;
            }

            $aheadBy = (int) $compare['ahead_by'];

            return $this->mergeStatusCache[$branch] = [
                'merged'    => $aheadBy === 0,
                'ahead_by'  => $aheadBy,
                'behind_by' => (int) ($compare['behind_by'] ?? 0),
            ];
        } catch (\Throwable $e) {
            return $this->mergeStatusCache[$branch] = $unknown;
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function fetchAllBranches(): array
    {
        $owner = config('app.github_owner');
        $repo = config('app.github_repo');
        $branches = [];
        $page = 1;

        do {
            $batch = $this->githubFetch("/repos/{$owner}/{$repo}/branches?per_page=100&page={$page}");
            if (!is_array($batch) || $batch === []) {
                break;
            }

            $branches = array_merge($branches, $batch);
            $page++;
        } while (count($batch) === 100);

        return $branches;
    }

    private function githubFetch(string $path): mixed
    {
        $token = config('app.github_token');
        $owner = config('app.github_owner');
        $repo = config('app.github_repo');

        if (!$token || !$owner || !$repo) {
            throw new \RuntimeException('Missing GitHub config (GITHUB_TOKEN, GITHUB_OWNER, GITHUB_REPO in .env)');
        }

        $response = Http::withHeaders([
            'Authorization' => "Bearer {$token}",
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ])->get("https://api.github.com{$path}");

        if ($response->failed()) {
            $body = $response->json() ?? [];
            $message = $body['message'] ?? $response->body();
            throw new \RuntimeException(is_string($message) ? $message : 'GitHub API error');
        }

        return $response->json();
    }
}
