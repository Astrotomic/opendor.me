<?php

use App\Enums\BlockReason;
use App\Models\Organization;
use App\Models\Repository;
use App\Models\User;
use App\View\Components\Web\Home\RandomRepositories;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

beforeEach(function () {
    Builder::macro('takeRandom', function (int $limit): Collection {
        /** @var Builder $this */

        return $this->limit($limit)->get();
    });
});

it('selects only repositories with visible owners', function () {
    $user = User::factory()->create();
    $organization = $this->organization();
    $blockedUser = User::factory()->create(['block_reason' => BlockReason::SPAM()]);
    $blockedOrganization = Organization::query()->create([
        'id' => 999999999,
        'name' => 'blocked-organization',
        'block_reason' => BlockReason::SPAM(),
    ]);

    $userRepository = Repository::factory()->for($user, 'owner')->create();
    $organizationRepository = Repository::factory()->for($organization, 'owner')->create();

    Repository::factory()->for($blockedUser, 'owner')->create();
    Repository::factory()->for($blockedOrganization, 'owner')->create();
    Repository::factory()->create([
        'owner_type' => $user->getMorphClass(),
        'owner_id' => 999999999,
    ]);
    Repository::factory()->for($user, 'owner')->create(['block_reason' => BlockReason::SPAM()]);

    $repositories = (new RandomRepositories(10))->repositories();

    expect($repositories->modelKeys())->toEqualCanonicalizing([
        $userRepository->id,
        $organizationRepository->id,
    ]);
    expect($repositories->every(fn (Repository $repository): bool => $repository->relationLoaded('owner') && $repository->owner !== null))->toBeTrue();
});

it('does not render a repository card if its owner cannot be resolved', function () {
    $owner = User::factory()->create(['block_reason' => BlockReason::SPAM()]);
    $repository = Repository::factory()->for($owner, 'owner')->create()->fresh();

    $this->blade('<x-card.repository :repository="$repository"/>', ['repository' => $repository])
        ->assertDontSee($repository->github_url);
});
