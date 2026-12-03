<?php

namespace App\View\Components\Web\Home;

use App\Models\Organization;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

class RandomRepositories extends Component
{
    public function __construct(
        protected int $limit = 3
    ) {}

    public function render(): View
    {
        return view('components.web.home.random-repositories');
    }

    public function repositories(): Collection
    {
        return Repository::query()
            ->whereHasMorph('owner', [Organization::class, User::class])
            ->with('owner')
            ->takeRandom($this->limit);
    }
}
