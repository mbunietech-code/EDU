<x-layouts.admin :title="$rr->reference" header="Research">

    {{-- The student is never named here: every text they wrote goes through hideStudent(). --}}
    <div class="mbui-page-header">
        <div class="min-w-0">
            <a href="{{ route('admin.research-supervision.index') }}" class="mbui-anchor text-sm">&larr; My supervised work</a>
            <p class="mt-2 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $rr->reference }} · {{ $rr->typeLabel() }} · {{ $rr->levelLabel() }}</p>
            <h1 class="mbui-title mt-1 [overflow-wrap:anywhere]">{{ $rr->hideStudent($rr->title) }}</h1>
            <p class="mt-2 text-sm text-gray-500">
                {{ $rr->status === 'active' ? ($rr->stage?->name ?? 'Received') : $rr->statusLabel() }} · {{ $rr->progress }}%
                @if ($rr->deadline) · Deadline {{ $rr->deadline->format('D, d M Y') }} @endif
            </p>
        </div>
    </div>

    @if ($errors->any())
        <x-mbui.alert type="warning" class="mt-4">{{ $errors->first() }}</x-mbui.alert>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="mbui-card p-5 sm:p-6">
                <h2 class="text-sm font-semibold text-gray-900">The work</h2>
                <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-xs text-gray-500">Field</dt><dd class="text-gray-900">{{ $rr->hideStudent($rr->field_of_study) ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Length</dt><dd class="text-gray-900">{{ $rr->pages ? $rr->pages.' pages' : '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Citation</dt><dd class="text-gray-900">{{ $rr->citationLabel() ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Purpose</dt><dd class="text-gray-900">{{ $rr->hideStudent($rr->purpose) ?: '—' }}</dd></div>
                </dl>
                <p class="mt-4 whitespace-pre-line border-t border-gray-100 pt-3 text-sm text-gray-700 [overflow-wrap:anywhere]">{{ $rr->hideStudent($rr->description) }}</p>
            </section>

            @php($byId = $rr->messages->keyBy('id'))
            @php($authorOf = fn ($m) => $m->is_from_admin ? ($m->user?->name ?? 'Team') : 'Student')
            @php($answering = $byId->get((int) old('reply_to_id')))
            <section id="messages" class="mbui-card p-5 sm:p-6" x-data="{ internal: {{ old('internal') || $answering?->is_internal ? 'true' : 'false' }}, reply: {{ \Illuminate\Support\Js::from($answering ? ['id' => $answering->id, 'name' => $authorOf($answering), 'text' => $rr->hideStudent($answering->quoteText()), 'internal' => $answering->is_internal] : null) }} }">
                <h2 class="text-sm font-semibold text-gray-900">Messages with the student</h2>
                <div class="mt-4 max-h-[36rem] space-y-3 overflow-y-auto pr-1" x-data x-init="$el.scrollTop = $el.scrollHeight">
                    @forelse ($rr->messages as $msg)
                        @php($staff = $msg->is_from_admin)
                        <div id="msg-{{ $msg->id }}" @class(['flex', 'justify-end' => $staff]) x-data="{ editing: {{ (int) old('edit_message_id') === $msg->id ? 'true' : 'false' }} }">
                            <div :class="editing && 'w-full'" @class([
                                'max-w-[85%] rounded-2xl px-4 py-2.5',
                                'border border-dashed border-gray-300 bg-gray-100 text-gray-900' => $msg->is_internal,
                                'bg-indigo-600 text-white' => $staff && ! $msg->is_internal,
                                'bg-gray-100 text-gray-900' => ! $staff,
                            ])>
                                <p class="text-xs opacity-80">
                                    @if ($msg->is_internal) Internal · @endif
                                    {{ $authorOf($msg) }} · {{ $msg->created_at->format('d M, H:i') }}
                                    @if ($msg->edited_at) · edited @endif
                                </p>
                                @if ($msg->reply_to_id)
                                    @php($target = $byId->get($msg->reply_to_id))
                                    <x-research-requests.quote :target="$target" :author="$target ? $authorOf($target) : null" :text="$target ? $rr->hideStudent($target->quoteText()) : null" />
                                @endif
                                @if ($msg->body)<p x-show="! editing" class="mt-0.5 whitespace-pre-line text-sm [overflow-wrap:anywhere]">{{ $staff ? $msg->body : $rr->hideStudent($msg->body) }}</p>@endif
                                @foreach ($msg->files as $file)
                                    <a href="{{ route('admin.research-supervision.file', [$rr, $file]) }}" class="mt-1.5 flex items-center gap-2 rounded-lg bg-white px-2 py-1.5 text-xs font-medium text-gray-900">
                                        <x-research-requests.icon name="paperclip" class="h-3.5 w-3.5" /> <span class="truncate">{{ $file->nameForInstructor($rr) }}</span><span class="shrink-0 opacity-70">{{ $file->sizeLabel() }}</span>
                                    </a>
                                @endforeach
                                <x-research-requests.edit-message :message="$msg"
                                    :action="$msg->wasSentBy(auth()->user(), asStaff: true) ? route('admin.research-supervision.message.update', [$rr, $msg]) : null"
                                    :reply="['id' => $msg->id, 'name' => $authorOf($msg), 'text' => $rr->hideStudent($msg->quoteText()), 'internal' => $msg->is_internal]" />
                            </div>
                        </div>
                    @empty
                        <p class="rounded-lg bg-gray-50 p-4 text-center text-sm text-gray-500">No messages yet.</p>
                    @endforelse
                </div>

                <form method="POST" action="{{ route('admin.research-supervision.message', $rr) }}" enctype="multipart/form-data" class="mt-4 border-t border-gray-100 pt-4" x-data="{ n: 0 }">
                    @csrf
                    <input type="hidden" name="internal" :value="internal ? 1 : 0">
                    <div class="mb-2 inline-flex rounded-lg bg-gray-100 p-0.5 text-sm">
                        <button type="button" @click="internal = false; if (reply && reply.internal) reply = null" class="rounded-md px-3 py-1 font-medium" :class="! internal ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600'">To the student</button>
                        <button type="button" @click="internal = true" class="rounded-md px-3 py-1 font-medium" :class="internal ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600'">Note to the team</button>
                    </div>
                    <x-research-requests.replying-to />
                    <label for="body" class="sr-only">Message</label>
                    <textarea id="body" name="body" rows="3" maxlength="5000" class="mbui-input" placeholder="Write a message…">{{ old('body') }}</textarea>
                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                        <label class="inline-flex cursor-pointer items-center gap-1.5 text-sm text-gray-600 hover:text-indigo-600">
                            <x-research-requests.icon name="paperclip" class="h-5 w-5" /> <span x-text="n ? n + ' file(s)' : 'Attach files'"></span>
                            <input type="file" name="files[]" multiple class="sr-only" @change="n = $event.target.files.length">
                        </label>
                        <x-mbui.button type="submit">Send</x-mbui.button>
                    </div>
                </form>
            </section>
        </div>

        <div class="space-y-6">
            @if ($rr->isActive())
                <section class="mbui-card p-5">
                    <h2 class="text-sm font-semibold text-gray-900">Send a draft or the final work</h2>
                    <form method="POST" action="{{ route('admin.research-supervision.deliver', $rr) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                        @csrf
                        <select name="kind" class="mbui-input" aria-label="Draft or final">
                            <option value="draft">Draft</option>
                            <option value="final">Final work</option>
                        </select>
                        <input type="file" name="files[]" multiple required class="block text-sm text-gray-600">
                        <input type="text" name="note" maxlength="500" class="mbui-input" placeholder="Note (optional)">
                        <x-mbui.button type="submit">Send to the student</x-mbui.button>
                    </form>
                </section>

                <section class="mbui-card p-5">
                    <h2 class="text-sm font-semibold text-gray-900">Progress</h2>
                    <form method="POST" action="{{ route('admin.research-supervision.stage', $rr) }}" class="mt-3 space-y-2">
                        @csrf
                        <select name="stage_id" class="mbui-input" aria-label="Stage">
                            @foreach ($stages as $s)
                                <option value="{{ $s->id }}" @selected($rr->stage_id === $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                        <input type="number" name="progress" min="0" max="99" class="mbui-input" placeholder="Progress % (optional)">
                        <textarea name="note" rows="2" maxlength="3000" class="mbui-input" placeholder="Note to the student (optional)"></textarea>
                        <x-mbui.button type="submit" variant="secondary">Save</x-mbui.button>
                    </form>
                </section>
            @endif

            <section class="mbui-card p-5">
                <h2 class="text-sm font-semibold text-gray-900">Files</h2>
                <div class="mt-3 space-y-2">
                    @forelse ($rr->files as $file)
                        <a href="{{ route('admin.research-supervision.file', [$rr, $file]) }}" class="block rounded-lg border border-gray-200 p-2.5 text-sm hover:border-indigo-300">
                            <span class="block truncate font-medium text-gray-900">{{ $file->nameForInstructor($rr) }}</span>
                            <span class="block text-xs text-gray-500">{{ $file->kindLabel() }} · {{ $file->sizeLabel() }}</span>
                        </a>
                    @empty
                        <p class="text-sm text-gray-500">No files yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>

</x-layouts.admin>
