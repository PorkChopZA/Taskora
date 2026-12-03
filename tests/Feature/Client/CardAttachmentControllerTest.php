<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Models\Attachment;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CardAttachmentControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $member;

    private User $colleague;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Attachment::DISK);

        $this->client = Client::factory()->onPlan('team')->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->colleague = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->administrator = Membership::factory()->admin()->for($this->client)->onBoards($this->board)->create()->user;
    }

    /**
     * A real 1x1 PNG (the container has no GD for UploadedFile::fake()->image()).
     */
    private function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    }

    private function storeUrl(?Card $card = null): string
    {
        return route('client.boards.cards.attachments.store', [$this->client, $this->board, $card ?? $this->card]);
    }

    private function upload(UploadedFile $file, ?User $by = null): Attachment
    {
        $this->actingAs($by ?? $this->member)->post($this->storeUrl(), ['file' => $file])->assertSessionHasNoErrors();

        return Attachment::query()->latest('id')->firstOrFail();
    }

    public function test_a_member_attaches_a_pdf_and_it_is_stored_under_the_client_and_card(): void
    {
        $response = $this->actingAs($this->member)->post($this->storeUrl(), [
            'file' => UploadedFile::fake()->create('Quote March.pdf', 120, 'application/pdf'),
        ]);

        $response->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]).'#attachments');
        $response->assertSessionHas('status', 'Attached Quote March.pdf.');

        $attachment = Attachment::sole();
        $this->assertSame('Quote March.pdf', $attachment->original_name);
        $this->assertSame('application/pdf', $attachment->mime_type);
        $this->assertSame($this->client->id, $attachment->client_id);
        $this->assertTrue($attachment->uploader->is($this->member));
        $this->assertSame("{$this->client->id}/{$this->card->id}/{$attachment->id}.pdf", $attachment->path);
        Storage::disk(Attachment::DISK)->assertExists($attachment->path);

        $activity = $this->card->activities()->sole();
        $this->assertSame(ActivityType::AttachmentAdded, $activity->type);
        $this->assertSame(['name' => 'Quote March.pdf'], $activity->data);
    }

    public function test_screenshots_and_office_documents_are_accepted(): void
    {
        $files = [
            $this->png('Screenshot.png'),
            UploadedFile::fake()->create('Budget.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            UploadedFile::fake()->create('Minutes.docx', 20, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            UploadedFile::fake()->create('Deck.pptx', 20, 'application/vnd.openxmlformats-officedocument.presentationml.presentation'),
        ];

        foreach ($files as $file) {
            $this->actingAs($this->member)->post($this->storeUrl(), ['file' => $file])->assertSessionHasNoErrors();
        }

        $this->assertSame(4, Attachment::count());
    }

    public function test_the_background_upload_answers_with_json(): void
    {
        $this->actingAs($this->member)
            ->postJson($this->storeUrl(), ['file' => $this->png('Screenshot 2026-12-03.png')])
            ->assertOk()
            ->assertJson(['status' => 'Attached Screenshot 2026-12-03.png.']);
    }

    public function test_scripts_and_other_types_are_refused(): void
    {
        $refused = [
            UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml'),
            UploadedFile::fake()->create('page.html', 5, 'text/html'),
            UploadedFile::fake()->create('notes.txt', 5, 'text/html'),
            UploadedFile::fake()->create('setup.exe', 5, 'application/x-msdownload'),
        ];

        foreach ($refused as $file) {
            $this->actingAs($this->member)->post($this->storeUrl(), ['file' => $file])
                ->assertSessionHasErrorsIn('attachments', 'file');
        }

        $this->assertSame(0, Attachment::count());
        $this->assertSame([], Storage::disk(Attachment::DISK)->allFiles());
    }

    public function test_files_over_ten_megabytes_are_refused(): void
    {
        $this->actingAs($this->member)
            ->post($this->storeUrl(), ['file' => UploadedFile::fake()->create('scan.pdf', 10 * 1024 + 1, 'application/pdf')])
            ->assertSessionHasErrorsIn('attachments', ['file' => 'Files can be up to 10 MB.']);

        $this->assertSame(0, Attachment::count());
    }

    public function test_a_lower_limit_for_a_proxy_in_front_is_shown_and_enforced(): void
    {
        config(['filesystems.uploads_max_megabytes' => 3]);

        $this->actingAs($this->member)
            ->post($this->storeUrl(), ['file' => UploadedFile::fake()->create('scan.pdf', 3 * 1024 + 1, 'application/pdf')])
            ->assertSessionHasErrorsIn('attachments', ['file' => 'Files can be up to 3 MB.']);
        $this->actingAs($this->member)
            ->post($this->storeUrl(), ['file' => UploadedFile::fake()->create('scan.pdf', 3 * 1024, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Attachment::count());
        $this->actingAs($this->member)
            ->get(route('client.cards.panel', [$this->client, $this->card]))
            ->assertSee('up to 3 MB each')
            ->assertSee('data-attachment-max-mb="3"', false);
    }

    public function test_a_plan_without_file_uploads_cannot_attach(): void
    {
        $client = Client::factory()->create();
        $board = Board::factory()->for($client)->create();
        $card = Card::factory()->for(Swimlane::factory()->for($board))->create();
        $member = Membership::factory()->for($client)->onBoards($board)->create()->user;

        $this->actingAs($member)
            ->post(route('client.boards.cards.attachments.store', [$client, $board, $card]), ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrorsIn('attachments', 'file');

        $this->assertSame(0, Attachment::count());

        $this->actingAs($member)
            ->get(route('client.cards.panel', [$client, $card]))
            ->assertOk()
            ->assertSee('data-attachments-unavailable', false)
            ->assertDontSee('data-attachment-form', false);
    }

    public function test_archived_cards_and_people_without_the_board_cannot_attach(): void
    {
        $archived = Card::factory()->archived()->for(Swimlane::factory()->for($this->board))->create();
        $outsider = Membership::factory()->for($this->client)->create()->user;
        $file = fn () => ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')];

        $this->actingAs($this->member)->post($this->storeUrl($archived), $file())->assertNotFound();
        $this->actingAs($outsider)->post($this->storeUrl(), $file())->assertForbidden();

        $this->assertSame(0, Attachment::count());
    }

    public function test_files_download_under_their_own_name(): void
    {
        $attachment = $this->upload(UploadedFile::fake()->create('Quote March.pdf', 10, 'application/pdf'));

        $response = $this->actingAs($this->colleague)
            ->get(route('client.boards.cards.attachments.show', [$this->client, $this->board, $this->card, $attachment]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Quote March.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_only_images_are_shown_inline_as_a_preview(): void
    {
        $image = $this->upload($this->png('Screenshot.png'));
        $pdf = $this->upload(UploadedFile::fake()->create('Quote.pdf', 10, 'application/pdf'));
        $url = fn (Attachment $attachment) => route('client.boards.cards.attachments.show', [$this->client, $this->board, $this->card, $attachment]).'?preview=1';

        $this->assertStringStartsWith('inline;', $this->actingAs($this->member)->get($url($image))->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment;', $this->actingAs($this->member)->get($url($pdf))->headers->get('Content-Disposition'));
    }

    public function test_people_without_the_board_cannot_download(): void
    {
        $attachment = $this->upload(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'));
        $outsider = Membership::factory()->for($this->client)->create()->user;

        $this->actingAs($outsider)
            ->get(route('client.boards.cards.attachments.show', [$this->client, $this->board, $this->card, $attachment]))
            ->assertForbidden();
    }

    public function test_an_attachment_is_only_found_through_its_own_card(): void
    {
        $attachment = $this->upload(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'));
        $otherCard = Card::factory()->for(Swimlane::factory()->for($this->board))->create();

        $this->actingAs($this->member)
            ->get(route('client.boards.cards.attachments.show', [$this->client, $this->board, $otherCard, $attachment]))
            ->assertNotFound();
    }

    public function test_files_stay_downloadable_after_a_downgrade(): void
    {
        $attachment = $this->upload(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'));
        $this->client->subscriptions()->delete();

        $this->actingAs($this->member)
            ->get(route('client.boards.cards.attachments.show', [$this->client, $this->board, $this->card, $attachment]))
            ->assertOk();
    }

    public function test_the_uploader_removes_their_file_and_it_is_deleted_from_storage(): void
    {
        $attachment = $this->upload(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'));

        $this->actingAs($this->member)
            ->delete(route('client.boards.cards.attachments.destroy', [$this->client, $this->board, $this->card, $attachment]))
            ->assertRedirect()
            ->assertSessionHas('status', 'Removed a.pdf.');

        $this->assertModelMissing($attachment);
        Storage::disk(Attachment::DISK)->assertMissing($attachment->path);
        $this->assertSame(ActivityType::AttachmentRemoved, $this->card->activities()->latest('id')->first()->type);
    }

    public function test_an_administrator_removes_anyones_file_but_a_colleague_cannot(): void
    {
        $attachment = $this->upload(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'));
        $url = route('client.boards.cards.attachments.destroy', [$this->client, $this->board, $this->card, $attachment]);

        $this->actingAs($this->colleague)->delete($url)->assertForbidden();
        $this->assertModelExists($attachment);

        $this->actingAs($this->administrator)->delete($url)->assertRedirect();
        $this->assertModelMissing($attachment);
    }

    public function test_the_card_shows_its_files_with_a_count(): void
    {
        $this->upload(UploadedFile::fake()->create('Quote March.pdf', 10, 'application/pdf'));

        $this->actingAs($this->colleague)
            ->get(route('client.cards.panel', [$this->client, $this->card]))
            ->assertOk()
            ->assertSee('data-attachment-form', false)
            ->assertSee('data-tab-count="files"', false)
            ->assertSee('Quote March.pdf')
            ->assertDontSee('aria-label="Remove Quote March.pdf"', false);
    }

    public function test_the_board_shows_how_many_files_a_card_has(): void
    {
        $this->upload(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'));
        $this->upload($this->png('Screenshot.png'));
        $plain = Card::factory()->for($this->card->swimlane)->create(['title' => 'No files here']);

        $html = $this->actingAs($this->colleague)
            ->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertOk()
            ->getContent();

        $faces = collect(explode('data-card="', $html))->skip(1)->keyBy(fn (string $chunk): string => strtok($chunk, '"'));
        $this->assertStringContainsString('title="2 files attached"', $faces[$this->card->id]);
        $this->assertStringNotContainsString('data-card-files', $faces[$plain->id]);
    }

    public function test_the_drawer_sends_back_a_card_face_with_the_file_count(): void
    {
        $this->upload(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'));

        $this->actingAs($this->member)
            ->get(route('client.cards.panel', [$this->client, $this->card]))
            ->assertSee('title="1 file attached"', false);
    }
}
