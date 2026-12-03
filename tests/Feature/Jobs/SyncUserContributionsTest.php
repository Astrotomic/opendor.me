<?php

use App\Jobs\SyncUserContributions;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::swap(new Factory);
    $this->freezeSecond();
});

it('releases the job without touching the user when a contribution collection is incomplete', function (?array $collection, int $successfulPages) {
    $user = User::factory()->registered()->create([
        'updated_at' => now()->subDay(),
    ]);
    $updatedAt = $user->updated_at;

    $sequence = Http::sequence();

    for ($page = 0; $page < $successfulPages; $page++) {
        $sequence->push([
            'data' => ['viewer' => ['contributionsCollection' => [
                'hasActivityInThePast' => true,
                'commitContributionsByRepository' => [],
            ]]],
        ]);
    }

    $sequence->push([
        'data' => ['viewer' => ['contributionsCollection' => $collection]],
        'errors' => [['type' => 'INTERNAL', 'message' => 'Something went wrong']],
    ]);

    Http::fake(['api.github.com/graphql' => $sequence]);

    $job = (new SyncUserContributions($user))->withFakeQueueInteractions();
    $job->handle();

    $job->assertReleased(300);
    expect($user->refresh()->updated_at)->toEqual($updatedAt);
    Http::assertSentCount($successfulPages + 1);
})->with([
    'null on first page' => [null, 0],
    'null on later page' => [null, 1],
    'missing history flag' => [['commitContributionsByRepository' => []], 0],
    'missing repositories' => [['hasActivityInThePast' => false], 0],
]);

it('touches the user only after the contribution history is fully scanned', function () {
    $user = User::factory()->registered()->create([
        'updated_at' => now()->subDay(),
    ]);

    Http::fake([
        'api.github.com/graphql' => Http::sequence()
            ->push([
                'data' => ['viewer' => ['contributionsCollection' => [
                    'hasActivityInThePast' => true,
                    'commitContributionsByRepository' => [],
                ]]],
            ])
            ->push([
                'data' => ['viewer' => ['contributionsCollection' => [
                    'hasActivityInThePast' => false,
                    'commitContributionsByRepository' => [],
                ]]],
            ]),
    ]);

    $job = (new SyncUserContributions($user))->withFakeQueueInteractions();
    $job->handle();

    $job->assertNotReleased();
    expect($user->refresh()->updated_at)->toEqual(now());
    Http::assertSentCount(2);
});
