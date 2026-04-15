<?php

namespace App\Http\Controllers\Web\Client;

use App\Http\Controllers\Controller;
use App\Http\Resources\Article\ArticleCollection;
use App\Http\Resources\Launchpad\LaunchpadCollection;
use App\Http\Resources\Staking\StakingCollection;
use App\Models\Launchpad\Launchpad;
use App\Models\Staking\Staking;
use App\Repositories\Article\ArticleRepository;
use Inertia\Inertia;

class HomeController extends Controller
{
    public function index()
    {
        // Get featured articles
        $articles = new ArticleCollection((new ArticleRepository())->featured());

        // Get active stakings (limit to 4)
        $stakings = Staking::query()
            ->visible()
            ->has('currency')
            ->with('currency.file')
            ->orderBy('id', 'desc')
            ->take(4)
            ->get();

        // Get active/upcoming launchpads (limit to 4)
        $launchpads = Launchpad::query()
            ->whereIn('progress', ['open', 'pending'])
            ->has('currency')
            ->with('currency.file')
            ->orderBy('id', 'desc')
            ->take(4)
            ->get();

        return Inertia::render('Home/Home', [
            'articles' => $articles,
            'stakings' => new StakingCollection($stakings),
            'launchpads' => new LaunchpadCollection($launchpads),
        ]);
    }
}
