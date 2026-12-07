<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ResearchRequest;
use App\Models\ResearchRequestStage;
use App\Models\Scholarship;
use App\Models\Testimonial;
use App\Models\Subscription;
use App\Models\LearningRoom;
use App\Models\User;
use App\Services\CurrencyRateService;
use App\Services\Learning\ProgressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function __construct(protected CurrencyRateService $currencyRates)
    {
    }

    public function index()
    {
        $user = auth()->user();

        // Admins have their own home: the admin panel, not the customer dashboard
        // (e.g. opening the site in a new tab during a live class).
        if ($user->is_admin) {
            return redirect()->route('admin.dashboard');
        }

        $subscriptions = $user->subscriptions()
            ->with(['product', 'plan'])
            ->latest()
            ->take(5)
            ->get();

        $activeSubscriptions = $user->subscriptions()
            ->with(['product', 'plan'])
            ->where('status', 'active')
            ->get();

        $pendingOrders = $user->orders()
            ->with(['product', 'plan', 'tool'])
            ->where('status', 'pending')
            ->latest()
            ->get();

        // Mbunie VPN has its own card in this section (it leads to vpn.mbuniehub.com).
        $featuredProducts = Product::published()
            ->featured()
            ->where('type', '!=', 'vpn')
            ->withCount('plans')
            ->get();

        $rates = $this->currencyRates->rates();

        $learning = $this->learningSummary($user);

        $research = $this->researchSummary($user);
        $nextActions = $this->nextActions($user, $research, $activeSubscriptions, $pendingOrders, $learning);
        $closingScholarships = $this->closingScholarships();
        $canShareStory = $this->canShareStory($user);

        return view('user.dashboard', compact('subscriptions', 'activeSubscriptions', 'pendingOrders', 'featuredProducts', 'rates', 'learning', 'research', 'nextActions', 'closingScholarships', 'canShareStory'));
    }

    /**
     * Compact "My Learning" block: live now, continue learning (3) and
     * upcoming sessions (3). Returns null — and the section is hidden — when
     * the learning tables are missing or anything goes wrong, so /dashboard
     * never breaks because of the learning feature.
     *
     * @return array{live:\Illuminate\Support\Collection,continue:\Illuminate\Support\Collection,upcoming:\Illuminate\Support\Collection}|null
     */
    protected function learningSummary(User $user): ?array
    {
        try {
            if (! Schema::hasTable('learning_rooms') || ! Schema::hasTable('learning_video_progress')) {
                return null;
            }

            $rooms = fn () => LearningRoom::query()->visibleTo($user)->with(['host:id,name']);

            return [
                'live' => $rooms()->live()->orderByDesc('started_at')->limit(3)->get(),
                'continue' => app(ProgressService::class)->continueWatching($user, 3),
                'upcoming' => $rooms()->upcoming()->limit(3)->get(),
            ];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** The customer's open research requests (progress cards) and what is waiting for them. Empty on any failure. */
    protected function researchSummary(User $user)
    {
        try {
            if (! Schema::hasTable('research_requests')) {
                return collect();
            }

            return ResearchRequest::query()->where('user_id', $user->id)->active()->with('stage')->latest('id')->take(3)->get();
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }

    /**
     * "Next for you": the few things worth doing now, most important first. Each item is
     * [icon, tone, title, text, href, cta]. Never more than three, so the card stays calm.
     *
     * @return list<array{tone:string,title:string,text:string,href:string,cta:string}>
     */
    protected function nextActions(User $user, $research, $activeSubscriptions, $pendingOrders, ?array $learning): array
    {
        $items = [];

        try {
            foreach ($research as $rr) {
                if ($rr->hasPendingQuote()) {
                    $items[] = ['tone' => 'amber', 'title' => 'A price is waiting for you', 'text' => $rr->reference.' · '.$rr->quoteLabel().'. Accept it so the team can start.', 'href' => route('user.research-requests.show', $rr), 'cta' => 'See the price'];
                } elseif ($rr->canBeCompletedByCustomer() || $rr->canRequestRevision()) {
                    $items[] = ['tone' => 'green', 'title' => $rr->canBeCompletedByCustomer() ? 'Your work is delivered' : 'A draft is ready to read', 'text' => $rr->reference.' · '.$rr->title, 'href' => route('user.research-requests.show', $rr), 'cta' => 'Open it'];
                }
            }

            $unread = $user->unreadChatMessagesCount();
            if ($unread > 0) {
                $items[] = ['tone' => 'indigo', 'title' => $unread.' new message'.($unread === 1 ? '' : 's'), 'text' => 'The team has written to you.', 'href' => route('user.chat.index'), 'cta' => 'Read'];
            }

            if ($pendingOrders->isNotEmpty()) {
                $o = $pendingOrders->first();
                $items[] = ['tone' => 'amber', 'title' => 'Finish your order', 'text' => $o->itemName().' is waiting for payment.', 'href' => route('user.payments.create', $o), 'cta' => 'Submit payment'];
            }

            foreach ($activeSubscriptions as $sub) {
                if ($sub->daysRemaining() <= 5) {
                    $items[] = ['tone' => 'red', 'title' => $sub->product->name.' ends '.($sub->daysRemaining() <= 0 ? 'today' : 'in '.$sub->daysRemaining().' day'.($sub->daysRemaining() === 1 ? '' : 's')), 'text' => 'Renew now so you do not lose access.', 'href' => route('public.products.show', $sub->product), 'cta' => 'Renew'];
                    break;
                }
            }

            if ($learning && $learning['live']->isNotEmpty()) {
                $room = $learning['live']->first();
                $items[] = ['tone' => 'red', 'title' => 'Live now: '.$room->title, 'text' => 'A class is happening right now.', 'href' => route('learn.rooms.live', $room), 'cta' => 'Join'];
            }

            if ($items === []) {
                $items[] = $research->isEmpty()
                    ? ['tone' => 'indigo', 'title' => 'Start your first research request', 'text' => 'Tell us what you need. It takes about two minutes.', 'href' => route('user.research-requests.create'), 'cta' => 'New request']
                    : ['tone' => 'green', 'title' => 'You are all caught up', 'text' => 'Nothing needs you right now. Keep learning while the team works.', 'href' => route('learn.dashboard'), 'cta' => 'Open My Learning'];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return array_slice($items, 0, 3);
    }

    /** Scholarships closing soonest, so there is always a reason to look. */
    protected function closingScholarships()
    {
        try {
            return Scholarship::published()->open()->whereNotNull('deadline')->orderBy('deadline')->take(3)->get();
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }

    /** A customer with finished work (or a long-standing active subscription) is asked to share their story. */
    protected function canShareStory(User $user): bool
    {
        try {
            if (! Schema::hasTable('testimonials') || $user->isGuest()) {
                return false;
            }

            if (Testimonial::where('user_id', $user->id)->exists()) {
                return false;
            }

            return ResearchRequest::where('user_id', $user->id)->where('status', ResearchRequest::COMPLETED)->exists()
                || $user->subscriptions()->where('status', 'active')->exists();
        } catch (\Throwable) {
            return false;
        }
    }
}
