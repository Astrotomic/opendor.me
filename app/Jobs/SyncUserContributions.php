<?php

namespace App\Jobs;

use App\Models\Repository;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Log;

class SyncUserContributions extends GithubJob
{
    public function __construct(
        protected User $user
    ) {
        parent::__construct();
        $this->timeout = CarbonInterval::minutes(5)->totalSeconds;
    }

    public function run(): void
    {
        if (! $this->user->hasGithubToken()) {
            return;
        }

        $end = CarbonImmutable::now();
        do {
            $start = $end->subMonths(3);

            $httpResponse = $this->user->github()->post('/graphql', [
                'query' => $this->query(),
                'variables' => [
                    'from' => $start->startOfDay()->toIso8601ZuluString(),
                    'to' => $end->endOfDay()->toIso8601ZuluString(),
                ],
            ]);

            $response = $httpResponse->json('data.viewer.contributionsCollection');

            if (
                ! is_array($response)
                || ! is_bool($response['hasActivityInThePast'] ?? null)
                || ! is_array($response['commitContributionsByRepository'] ?? null)
            ) {
                Log::warning('GitHub returned an incomplete contribution collection.', [
                    'user_id' => $this->user->id,
                    'request_id' => $httpResponse->header('X-GitHub-Request-Id'),
                    'error_types' => $httpResponse->json('errors.*.type', []),
                ]);

                $this->release(now()->addMinutes(5));

                return;
            }

            foreach (data_get($response, 'commitContributionsByRepository.*.repository.nameWithOwner', []) as $name) {
                $repository = Repository::fromName($name);

                if ($repository === null) {
                    continue;
                }

                $repository->contributors()->syncWithoutDetaching($this->user);
            }

            $end = $start;
        } while ($response['hasActivityInThePast']);

        $this->user->touch();
    }

    protected function query(): string
    {
        return <<<'QUERY'
        query(
          $from: DateTime,
          $to: DateTime
        ) {
          viewer {
            contributionsCollection(from: $from, to: $to) {
              hasActivityInThePast
              commitContributionsByRepository(maxRepositories: 100) {
                repository {
                  nameWithOwner
                }
              }
            }
          }
        }
        QUERY;
    }
}
