<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\View\View;

/**
 * A client's home page. Until real features land (plan Phase 6) it shows the dashboard-ui preview with
 * sample data (ADR-4), clearly marked as such.
 */
class HomeController extends Controller
{
    public function __invoke(Client $client): View
    {
        return view('client.home', [
            'client' => $client,
            'completed' => [
                'count' => 18,
                'contributors' => ['Lerato Dlamini', 'Pieter van Wyk', 'Aisha Patel'],
                'contributorCount' => 7,
                // Tasks completed on each of the last seven days, oldest first.
                'days' => [2, 4, 3, 5, 3, 6, 4],
            ],
            'sprint' => [
                'name' => 'Website relaunch, sprint 3',
                'progress' => 65,
                'detail' => '13 of 20 tasks done. The sprint ends on Friday.',
            ],
            'activity' => [
                'Overview' => [
                    ['person' => 'Pieter van Wyk', 'text' => 'Moved "Hero banner copy" to Review'],
                    ['person' => 'Aisha Patel', 'text' => 'Completed "Set up staging server"'],
                ],
                'Comments' => [
                    ['person' => 'Lerato Dlamini', 'text' => 'The new checkout flow looks great.'],
                    ['person' => 'Sipho Ndlovu', 'text' => 'Can we move the launch call to 10:00?'],
                ],
                'Mentions' => [
                    ['person' => 'Aisha Patel', 'text' => 'Could you review the pricing table copy?'],
                ],
            ],
            'timer' => [
                'project' => 'Website relaunch',
                'elapsed' => ['00', '00', '00'],
                'recent' => [
                    ['task' => 'Client kickoff call', 'duration' => '00:45:00'],
                    ['task' => 'Wireframe landing page', 'duration' => '02:45:40'],
                ],
            ],
            'myTasks' => [
                ['title' => 'Landing page', 'detail' => 'Collect inspiration for the new landing page.', 'chips' => [['Today', 'danger'], ['To do', 'warning']], 'due' => '28 Nov'],
                ['title' => 'Quarterly report', 'detail' => 'Draft the Q4 delivery summary for the board.', 'chips' => [['In progress', 'primary']], 'due' => '2 Dec'],
            ],
            'teamStatus' => [
                'away' => [
                    ['person' => 'Sipho Ndlovu', 'role' => 'Backend developer', 'minutes' => 25],
                    ['person' => 'Lerato Dlamini', 'role' => 'Project manager', 'minutes' => 12],
                ],
                'off' => [
                    ['person' => 'Thandi Mokoena', 'role' => 'UI designer'],
                ],
            ],
            'project' => [
                'name' => 'Website relaunch',
                'status' => 'In progress',
                'manager' => 'Lerato Dlamini',
                'lead' => 'Pieter van Wyk',
                'team' => ['Aisha Patel', 'Sipho Ndlovu', 'Thandi Mokoena'],
                'moreMembers' => 4,
            ],
        ]);
    }
}
