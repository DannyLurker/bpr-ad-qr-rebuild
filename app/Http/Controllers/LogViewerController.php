<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Logs\LogViewerService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class LogViewerController extends Controller
{
    public function __construct(
        private readonly LogViewerService $logService,
    ) {}

    /**
     * Write the fail closed page open audit row, then render the log viewers (spec 0016, AC-1, AC-5).
     */
    public function __invoke(Request $request): Response
    {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $this->logService->recordPageViewed($request, $actor);

        return Inertia::render('logs/Index');
    }
}
