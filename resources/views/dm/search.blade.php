<x-dm.layout title="Search">
    <x-dm.page-head title="Search" subtitle="Posts, content, campaigns, assets and leads you are allowed to see." />
    <form method="GET" class="mb-6 flex gap-2"><input name="q" value="{{ $q }}" autofocus placeholder="Type at least 2 characters" class="w-full max-w-lg rounded-lg border-gray-300 text-sm" aria-label="Search"><x-dm.btn variant="secondary">Search</x-dm.btn></form>
    @if (mb_strlen($q) < 2)
        <x-dm.card><x-dm.empty title="Start typing to search" icon="search" /></x-dm.card>
    @elseif (collect($r)->every->isEmpty())
        <x-dm.card><x-dm.empty title="No results for “{{ $q }}”" icon="search" /></x-dm.card>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            @foreach (['posts' => 'Posts', 'content' => 'Content', 'campaigns' => 'Campaigns', 'assets' => 'Assets', 'leads' => 'Leads'] as $k => $label)
                @continue($r[$k]->isEmpty())
                <x-dm.card :title="$label" flush>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($r[$k] as $x)
                            <li class="px-5 py-2.5">
                                @switch($k)
                                    @case('posts')<a class="fin-link" href="{{ route('dm.posts.show', $x) }}">{{ $x->code }} · {{ $x->title }}</a> <x-dm.badge :status="$x->status" :label="config('digital.post_statuses.'.$x->status)" />@break
                                    @case('content')<a class="fin-link" href="{{ route('dm.studio.show', $x) }}">{{ $x->code }} · {{ $x->title }}</a>@break
                                    @case('campaigns')<a class="fin-link" href="{{ route('dm.campaigns.show', $x) }}">{{ $x->code }} · {{ $x->name }}</a>@break
                                    @case('assets')<a class="fin-link" href="{{ route('dm.assets.index', ['q' => $x->code]) }}">{{ $x->code }} · {{ $x->title }}</a>@break
                                    @case('leads')<a class="fin-link" href="{{ route('dm.leads.show', $x) }}">{{ $x->code }} · {{ $x->name }}</a> <span class="text-xs text-gray-500">{{ config('digital.lead_stages.'.$x->stage) }}</span>@break
                                @endswitch
                            </li>
                        @endforeach
                    </ul>
                </x-dm.card>
            @endforeach
        </div>
    @endif
</x-dm.layout>
