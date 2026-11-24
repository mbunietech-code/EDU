<x-hr.layout title="Messages">
    <x-hr.page-head title="Messages" subtitle="HR conversations inside the system. Nothing is emailed.">
        <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'compose')">New message</x-hr.btn>
    </x-hr.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-hr.card title="Inbox" class="lg:col-span-2" flush>
            @forelse ($inbox as $m)
                <div class="border-b border-gray-100 px-5 py-4 last:border-0">
                    <p class="flex justify-between text-sm"><span class="font-semibold text-gray-900">{{ $m->subject }}</span><span class="text-xs text-gray-500">{{ $m->created_at->diffForHumans() }}</span></p>
                    <p class="text-xs text-gray-500">From {{ $m->sender?->name }}</p>
                    <p class="mt-2 whitespace-pre-line text-sm text-gray-700">{{ $m->body }}</p>
                    @if ($m->link)<a href="{{ $m->link }}" class="fin-link mt-2 inline-block text-xs">Open related record</a>@endif
                </div>
            @empty
                <x-hr.empty title="No messages" icon="chat" />
            @endforelse
            <div class="px-5 py-3">{{ $inbox->links() }}</div>
        </x-hr.card>
        <x-hr.card title="Sent" flush>
            @forelse ($sent as $m)
                <div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0"><p class="font-medium">{{ $m->subject }}</p><p class="text-xs text-gray-500">To {{ $m->recipient?->name }} · {{ $m->created_at->format('d M H:i') }} · {{ $m->read_at ? 'read' : 'unread' }}</p></div>
            @empty
                <p class="px-5 py-4 text-sm text-gray-500">Nothing sent yet.</p>
            @endforelse
        </x-hr.card>
    </div>
    <x-hr.modal name="compose" title="New message">
        <form method="POST" action="{{ route('hr.messages.send') }}" class="space-y-4">
            @csrf
            <x-hr.field label="To" name="to_user_id" required :options="$recipients" blank="Choose…" />
            <x-hr.field label="Subject" name="subject" required />
            <x-hr.field label="Message" name="body" type="textarea" required />
            <div class="flex justify-end"><x-hr.btn icon="send">Send</x-hr.btn></div>
        </form>
    </x-hr.modal>
</x-hr.layout>
