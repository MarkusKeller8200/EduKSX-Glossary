<?php

namespace App\Http\Controllers\Admin;

use App\Access\RoleRequests;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\PublicationRelease;
use App\Models\Role;
use App\Models\Source;
use App\Models\Term;
use App\Models\User;
use App\Support\UpdateCheck;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Startseite der Administration (nur angemeldet, Zugang «administration.access», Architektur #132). */
class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/dashboard', [
            'admins' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('key', [Role::ADMIN, Role::DEVELOPER]))->count(),
            'stats' => [
                'terms' => Term::query()->current()->count(),
                'published' => Term::query()->published()->count(),
                'categories' => Category::query()->count(),
                'sources' => Source::query()->count(),
                'release' => PublicationRelease::query()->max('id'),
            ],
            // Neue Version verfügbar (#176): nur für das Recht «system»
            'update' => Gate::allows('system') && UpdateCheck::status()['neu'] ? UpdateCheck::status() : null,
            // offene Bewerbungen als Moderator/in (#460): nur für «manage-users»
            'anfragen' => Gate::allows('manage-users') ? RoleRequests::openCount() : 0,
        ]);
    }
}
