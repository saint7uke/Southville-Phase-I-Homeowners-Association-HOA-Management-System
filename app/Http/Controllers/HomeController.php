<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Household;
use App\Models\Project;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\View\View;

final class HomeController extends Controller
{
    public function __invoke(): View
    {
        $announcements = Announcement::query()->visibleToPublic()->latest('published_at')->limit(3)->get();
        $settings = SystemSetting::current();
        $projects = Project::query()->published()->with(['primaryImage', 'oldestImage'])->latest('project_date')->limit(12)->get()->map(fn ($project) => [
            'id' => $project->id, 'title' => $project->title, 'description' => $project->description, 'date' => $project->project_date->toDateString(),
            'images' => ($image = $project->effectivePrimaryImage()) ? [['url' => route('projects.image', $image), 'alt' => $image->alt_text]] : [],
        ])->all();
        $branding = [
            'hoaName' => $settings->hoa_name,
            'contactEmail' => 'hoasouthville@gmail.com',
            'address' => $settings->address,
            'logoUrl' => $settings->logo_path ? route('branding.logo') : asset('images/HOA.png'),
        ];

        $communityStatistics = [
            'residents' => User::query()->where('account_status', 'Active')
                ->whereHas('homeowner')
                ->whereHas('roles', fn ($query) => $query->where('name', 'homeowner'))
                ->whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['hoa_admin', 'hoa_staff']))
                ->count(),
            'households' => Household::query()->count(),
        ];

        return view('landing.index', compact('announcements', 'branding', 'projects', 'communityStatistics'));
    }
}
