<?php

namespace App\Enums;

/**
 * Things that happen to a card, as recorded in its activity log (ADR-12).
 */
enum ActivityType: string
{
    case Created = 'created';
    case Moved = 'moved';
    case Renamed = 'renamed';
    case DescriptionChanged = 'description_changed';
    case DueDateSet = 'due_date_set';
    case DueDateCleared = 'due_date_cleared';
    case Assigned = 'assigned';
    case Unassigned = 'unassigned';
    case Archived = 'archived';
    case Restored = 'restored';
    case Commented = 'commented';
    case LabelAdded = 'label_added';
    case LabelRemoved = 'label_removed';
    case ChecklistItemAdded = 'checklist_item_added';
    case ChecklistItemChecked = 'checklist_item_checked';
    case ChecklistItemUnchecked = 'checklist_item_unchecked';
    case ChecklistItemDeleted = 'checklist_item_deleted';
    case ChecklistTemplateApplied = 'checklist_template_applied';
    case PriorityChanged = 'priority_changed';
    case AttachmentAdded = 'attachment_added';
    case AttachmentRemoved = 'attachment_removed';
    case CommentRequested = 'comment_requested';
    case CommentRequestRevoked = 'comment_request_revoked';

    /**
     * What happened, after the person's name: "moved this card from To do to Doing".
     *
     * @param  array<string, mixed>  $data
     */
    public function describe(array $data): string
    {
        return match ($this) {
            self::Created => 'added this card to '.($data['swimlane'] ?? 'the board'),
            self::Moved => 'moved this card from '.($data['from'] ?? '?').' to '.($data['to'] ?? '?'),
            self::Renamed => 'renamed this card from "'.($data['from'] ?? '').'"',
            self::DescriptionChanged => 'changed the description',
            self::DueDateSet => 'set the due date to '.($data['due_on'] ?? '?'),
            self::DueDateCleared => 'removed the due date',
            self::Assigned => 'assigned '.($data['name'] ?? 'someone'),
            self::Unassigned => 'unassigned '.($data['name'] ?? 'someone'),
            self::Archived => 'archived this card',
            self::Restored => 'restored this card',
            self::Commented => isset($data['outside_email']) ? 'commented through an outside comment request' : 'commented',
            self::LabelAdded => 'added the label '.($data['name'] ?? '?'),
            self::LabelRemoved => 'removed the label '.($data['name'] ?? '?'),
            self::ChecklistItemAdded => 'added "'.($data['body'] ?? '').'" to the checklist',
            self::ChecklistItemChecked => 'ticked "'.($data['body'] ?? '').'"',
            self::ChecklistItemUnchecked => 'unticked "'.($data['body'] ?? '').'"',
            self::ChecklistItemDeleted => 'removed "'.($data['body'] ?? '').'" from the checklist',
            self::PriorityChanged => 'changed the priority from '.($data['from'] ?? '?').' to '.($data['to'] ?? '?'),
            self::AttachmentAdded => 'attached "'.($data['name'] ?? '').'"',
            self::AttachmentRemoved => 'removed the attachment "'.($data['name'] ?? '').'"',
            self::CommentRequested => 'asked '.($data['email'] ?? 'someone outside the team').' for a comment',
            self::CommentRequestRevoked => 'revoked the comment request to '.($data['email'] ?? 'someone outside the team'),
            self::ChecklistTemplateApplied => 'added the checklist template '.($data['name'] ?? '?').' ('.($data['count'] ?? 0).' '.(($data['count'] ?? 0) === 1 ? 'item' : 'items').')',
        };
    }
}
