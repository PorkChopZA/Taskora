<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardComment;
use App\Models\ChecklistItem;
use App\Models\ChecklistTemplate;
use App\Models\Client;
use App\Models\CommentRequest;
use App\Models\Invitation;
use App\Models\Label;
use App\Models\Membership;
use App\Models\SupportTicket;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Tenant isolation (ADR-5): every client route answers 404 to people outside the client.
 */
class SetCurrentClientTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every route under /{client}, with a way to build its parameters for a given client.
     *
     * @return array<string, array{string, string}>
     */
    public static function clientRoutes(): array
    {
        return [
            'home' => ['get', 'client.home'],
            'members' => ['get', 'client.members.index'],
            'update member' => ['patch', 'client.members.update'],
            'remove member' => ['delete', 'client.members.destroy'],
            'invite' => ['post', 'client.invitations.store'],
            'resend invitation' => ['post', 'client.invitations.resend'],
            'revoke invitation' => ['delete', 'client.invitations.destroy'],
            'boards' => ['get', 'client.boards.index'],
            'create board' => ['post', 'client.boards.store'],
            'show board' => ['get', 'client.boards.show'],
            'edit board' => ['get', 'client.boards.edit'],
            'update board' => ['put', 'client.boards.update'],
            'archive board' => ['post', 'client.boards.archive'],
            'restore board' => ['delete', 'client.boards.restore'],
            'add board admin' => ['post', 'client.boards.admins.store'],
            'remove board admin' => ['delete', 'client.boards.admins.destroy'],
            'give board access' => ['post', 'client.boards.members.store'],
            'remove board access' => ['delete', 'client.boards.members.destroy'],
            'add swimlane' => ['post', 'client.boards.swimlanes.store'],
            'rename swimlane' => ['patch', 'client.boards.swimlanes.update'],
            'swimlane colours' => ['put', 'client.boards.swimlane-colours.update'],
            'move swimlane' => ['patch', 'client.boards.swimlanes.move'],
            'archive swimlane' => ['post', 'client.boards.swimlanes.archive'],
            'restore swimlane' => ['delete', 'client.boards.swimlanes.restore'],
            'add card' => ['post', 'client.boards.swimlanes.cards.store'],
            'show card' => ['get', 'client.boards.cards.show'],
            'update card' => ['patch', 'client.boards.cards.update'],
            'move card' => ['patch', 'client.boards.cards.move'],
            'set card priority' => ['put', 'client.boards.cards.priority.update'],
            'archive card' => ['post', 'client.boards.cards.archive'],
            'restore card' => ['delete', 'client.boards.cards.restore'],
            'assign' => ['post', 'client.boards.cards.assignees.store'],
            'unassign' => ['delete', 'client.boards.cards.assignees.destroy'],
            'follow' => ['post', 'client.boards.cards.followers.store'],
            'unfollow' => ['delete', 'client.boards.cards.followers.destroy'],
            'my tasks' => ['get', 'client.my-tasks'],
            'reports' => ['get', 'client.reports.index'],
            'report' => ['get', 'client.reports.show'],
            'download report' => ['get', 'client.reports.download'],
            'choose member reports' => ['put', 'client.members.reports.update'],
            'require two-factor' => ['put', 'client.members.two-factor.update'],
            'reset member two-factor' => ['delete', 'client.members.two-factor.destroy'],
            'plan' => ['get', 'client.plan.show'],
            'plan checkout' => ['post', 'client.plan.checkout'],
            'plan return' => ['get', 'client.plan.return'],
            'plan checkout cancelled' => ['get', 'client.plan.cancelled'],
            'plan members' => ['put', 'client.plan.members'],
            'choose what to keep' => ['get', 'client.plan.keep'],
            'save what to keep' => ['put', 'client.plan.keep.update'],
            'cancel plan' => ['delete', 'client.plan.cancel'],
            'support' => ['get', 'client.support.index'],
            'open support ticket' => ['post', 'client.support.store'],
            'show support ticket' => ['get', 'client.support.show'],
            'comment on support ticket' => ['post', 'client.support.comment'],
            'incoming cards' => ['get', 'client.incoming-cards'],
            'calendar' => ['get', 'client.calendar'],
            'card drawer' => ['get', 'client.cards.panel'],
            'add comment' => ['post', 'client.boards.cards.comments.store'],
            'edit comment' => ['patch', 'client.boards.cards.comments.update'],
            'delete comment' => ['delete', 'client.boards.cards.comments.destroy'],
            'request outside comment' => ['post', 'client.boards.cards.comment-requests.store'],
            'revoke outside comment request' => ['delete', 'client.boards.cards.comment-requests.destroy'],
            'add attachment' => ['post', 'client.boards.cards.attachments.store'],
            'download attachment' => ['get', 'client.boards.cards.attachments.show'],
            'delete attachment' => ['delete', 'client.boards.cards.attachments.destroy'],
            'add label' => ['post', 'client.boards.labels.store'],
            'edit label' => ['patch', 'client.boards.labels.update'],
            'delete label' => ['delete', 'client.boards.labels.destroy'],
            'set card labels' => ['put', 'client.boards.cards.labels.update'],
            'add checklist item' => ['post', 'client.boards.cards.checklist.store'],
            'tick checklist item' => ['patch', 'client.boards.cards.checklist.update'],
            'delete checklist item' => ['delete', 'client.boards.cards.checklist.destroy'],
            'move checklist item' => ['patch', 'client.boards.cards.checklist.move'],
            'apply checklist template' => ['post', 'client.boards.cards.checklist-template.store'],
            'checklist templates' => ['get', 'client.checklist-templates.index'],
            'create checklist template' => ['post', 'client.checklist-templates.store'],
            'edit checklist template' => ['get', 'client.checklist-templates.edit'],
            'update checklist template' => ['put', 'client.checklist-templates.update'],
            'delete checklist template' => ['delete', 'client.checklist-templates.destroy'],
        ];
    }

    private function urlFor(string $route, Client $client): string
    {
        $board = str_contains($route, 'boards.') && ! in_array($route, ['client.boards.index', 'client.boards.store'], true)
            ? Board::factory()->for($client)->create()
            : null;
        $swimlane = str_contains($route, 'swimlanes.') && $route !== 'client.boards.swimlanes.store'
            ? Swimlane::factory()->for($board)->create()
            : null;
        $board ??= $route === 'client.cards.panel' ? Board::factory()->for($client)->create() : null;
        $card = str_contains($route, '.cards.') && $route !== 'client.boards.swimlanes.cards.store'
            ? Card::factory()->for(Swimlane::factory()->for($board))->create()
            : null;
        $assignee = $route === 'client.boards.cards.assignees.destroy'
            ? Membership::factory()->for($client)->create()->user
            : null;
        $assignee && $card->assignees()->attach($assignee->id, ['client_id' => $client->id]);
        $follower = $route === 'client.boards.cards.followers.destroy'
            ? Membership::factory()->for($client)->create()->user
            : null;
        $follower && $card->addFollower($follower);
        $boardAdmin = $route === 'client.boards.admins.destroy'
            ? Membership::factory()->for($client)->create()->user
            : null;
        $boardAdmin && $board->admins()->attach($boardAdmin->id, ['client_id' => $client->id]);
        $boardMember = $route === 'client.boards.members.destroy'
            ? Membership::factory()->for($client)->onBoards($board)->create()->user
            : null;
        $comment = in_array($route, ['client.boards.cards.comments.update', 'client.boards.cards.comments.destroy'], true)
            ? CardComment::factory()->for($card)->create()
            : null;

        return route($route, array_filter([
            'client' => $client,
            'membership' => str_contains($route, 'members.') && ! str_ends_with($route, 'index') ? Membership::factory()->for($client)->create() : null,
            'invitation' => str_contains($route, 'invitations.') && ! str_ends_with($route, 'store') ? Invitation::factory()->for($client)->create() : null,
            'board' => $route === 'client.cards.panel' ? null : $board,
            'swimlane' => $swimlane,
            'card' => $card,
            'assignee' => $assignee,
            'follower' => $follower,
            'admin' => $boardAdmin,
            'member' => $boardMember,
            'comment' => $comment,
            'commentRequest' => $route === 'client.boards.cards.comment-requests.destroy' ? CommentRequest::factory()->for($card)->create() : null,
            'attachment' => in_array($route, ['client.boards.cards.attachments.show', 'client.boards.cards.attachments.destroy'], true) ? Attachment::factory()->for($card)->create() : null,
            'label' => in_array($route, ['client.boards.labels.update', 'client.boards.labels.destroy'], true) ? Label::factory()->for($board)->create() : null,
            'checklistItem' => str_contains($route, '.checklist.') && $route !== 'client.boards.cards.checklist.store' ? ChecklistItem::factory()->for($card)->create() : null,
            'report' => str_starts_with($route, 'client.reports.') && $route !== 'client.reports.index' ? 'open' : null,
            'supportTicket' => in_array($route, ['client.support.show', 'client.support.comment'], true) ? SupportTicket::factory()->for($client)->create() : null,
            'checklistTemplate' => in_array($route, ['client.checklist-templates.edit', 'client.checklist-templates.update', 'client.checklist-templates.destroy'], true) ? ChecklistTemplate::factory()->for($client)->create() : null,
        ]));
    }

    public function test_every_client_route_is_covered_by_this_test(): void
    {
        $clientRoutes = collect(app('router')->getRoutes()->getRoutesByName())
            ->keys()
            ->filter(fn (string $name): bool => str_starts_with($name, 'client.'))
            ->sort()
            ->values()
            ->all();

        $covered = collect(self::clientRoutes())->pluck(1)->sort()->values()->all();

        $this->assertSame($clientRoutes, $covered, 'Add new client routes to clientRoutes() so their isolation is tested.');
    }

    #[DataProvider('clientRoutes')]
    public function test_a_member_of_another_client_gets_404(string $method, string $route): void
    {
        $outsider = Membership::factory()->admin()->create()->user;
        $url = $this->urlFor($route, Client::factory()->create());

        $this->actingAs($outsider)->{$method}($url)->assertNotFound();
    }

    #[DataProvider('clientRoutes')]
    public function test_guests_are_redirected_to_sign_in(string $method, string $route): void
    {
        $this->{$method}($this->urlFor($route, Client::factory()->create()))->assertRedirect(route('login'));
    }

    public function test_an_unknown_or_deleted_client_slug_gets_404(): void
    {
        $user = User::factory()->create();
        $deleted = Membership::factory()->for($user)->create()->client;
        $deleted->delete();

        $this->actingAs($user)->get('/no-such-client')->assertNotFound();
        $this->actingAs($user)->get(route('client.home', $deleted))->assertNotFound();
    }

    public function test_members_of_a_suspended_client_see_the_suspended_page(): void
    {
        $membership = Membership::factory()->admin()->for(Client::factory()->suspended()->state(['name' => 'Bayside Books']))->create();

        $this->actingAs($membership->user)->get(route('client.home', $membership->client))
            ->assertForbidden()
            ->assertSee('Bayside Books is suspended');
        $this->actingAs($membership->user)->get(route('client.members.index', $membership->client))->assertForbidden();
    }

    public function test_platform_admins_can_open_any_client_even_a_suspended_one(): void
    {
        $admin = User::factory()->platformAdmin()->create();
        $suspended = Client::factory()->suspended()->create();

        $this->actingAs($admin)->get(route('client.home', $suspended))->assertOk();
        $this->actingAs($admin)->get(route('client.members.index', $suspended))->assertOk();
    }

    public function test_someone_removed_from_a_client_loses_access_straight_away(): void
    {
        $membership = Membership::factory()->create();
        $this->actingAs($membership->user)->get(route('client.home', $membership->client))->assertOk();

        $membership->delete();

        $this->actingAs($membership->user->fresh())->get(route('client.home', $membership->client))->assertNotFound();
    }

    public function test_members_who_are_not_administrators_get_403_on_admin_pages(): void
    {
        $membership = Membership::factory()->create();

        $this->actingAs($membership->user)->get(route('client.members.index', $membership->client))->assertForbidden();
    }
}
