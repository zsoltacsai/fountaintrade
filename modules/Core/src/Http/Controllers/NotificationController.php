<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\Notifications\NotificationInbox;
use FountainTrade\Core\Contracts\Notifications\NotificationItem;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use FountainTrade\Core\Http\Requests\NotificationIndexRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class NotificationController
{
    use ChoosesResponseFormat;

    private const int PER_PAGE = 20;

    public function __construct(
        private NotificationInbox $inbox,
        private IntlFormatter $intl,
        private TenantTimezone $timezones,
    ) {}

    public function index(NotificationIndexRequest $request): InertiaResponse|JsonResponse
    {
        $user = $this->user($request);
        $filter = $request->validated('filter') === 'unread' ? 'unread' : 'all';
        $pageNumber = (int) ($request->validated('page') ?? 1);

        $page = $this->inbox->page($user, $pageNumber, self::PER_PAGE, $filter === 'unread');
        $items = array_map(fn (NotificationItem $item): array => $this->serialize($item), $page->items);
        $unread = $this->inbox->unreadCount($user);

        if ($this->wantsJson($request)) {
            return response()->json([
                'notifications' => $items,
                'page' => $page->page,
                'has_more' => $page->hasMore,
                'unread' => $unread,
            ]);
        }

        return Inertia::render('core/Notifications', [
            'notifications' => $items,
            'filter' => $filter,
            'page' => $page->page,
            'hasMore' => $page->hasMore,
            'unread' => $unread,
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse|RedirectResponse
    {
        $user = $this->user($request);

        abort_unless($this->inbox->markRead($user, $notification), 404);

        if ($this->wantsJson($request)) {
            return response()->json(['unread' => $this->inbox->unreadCount($user)]);
        }

        return back();
    }

    public function markAllRead(Request $request): JsonResponse|RedirectResponse
    {
        $user = $this->user($request);

        $marked = $this->inbox->markAllRead($user);

        if ($this->wantsJson($request)) {
            return response()->json(['marked' => $marked, 'unread' => 0]);
        }

        return back();
    }

    /**
     * @return array{id: string, title: string, body: string, url: string|null, read: bool, created_at: string, created_at_formatted: string}
     */
    private function serialize(NotificationItem $item): array
    {
        return [
            'id' => $item->id,
            'title' => $item->title,
            'body' => $item->body,
            'url' => $item->url,
            'read' => $item->isRead(),
            'created_at' => $item->createdAt->toIso8601String(),
            'created_at_formatted' => $this->intl->formatDateTime($item->createdAt, app()->getLocale(), $this->timezones->current()),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
