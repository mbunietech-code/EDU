<x-hr.layout :title="$c->code" module="offboarding" :crumbs="['Offboarding' => route('hr.offboarding.index'), $c->code => null]">
    <x-hr.page-head :title="($c->staff?->fullName() ?? 'Person').' · exit'" :subtitle="$c->code.' · '.ucfirst(str_replace('_', ' ', $c->exit_type)).' · last day '.hr_date($c->last_day)">
        <x-hr.badge :status="$c->status === 'open' ? 'open' : 'approved'" :label="$c->status" />
    </x-hr.page-head>
    @php $groups = $c->tasks->groupBy('area'); $openMandatory = $c->tasks->where('mandatory', true)->where('status', '!=', 'completed')->count(); @endphp
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-hr.card title="Clearance checklist" :subtitle="$openMandatory ? $openMandatory.' mandatory item(s) open' : 'All mandatory items cleared'" flush>
                @foreach (['hr' => 'HR', 'manager' => 'Manager', 'it' => 'IT', 'finance' => 'Finance', 'assets' => 'Assets'] as $area => $label)
                    @continue(! $groups->has($area))
                    <p class="border-b border-gray-100 bg-gray-50 px-5 py-2 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $label }}</p>
                    @foreach ($groups[$area] as $t)
                        <div class="flex items-center gap-3 border-b border-gray-100 px-5 py-3 last:border-0">
                            <span class="flex h-5 w-5 items-center justify-center rounded-full {{ $t->status === 'completed' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-400' }}"><x-hr.icon name="tick" class="h-3.5 w-3.5" /></span>
                            <div class="min-w-0 flex-1"><p class="text-sm {{ $t->status === 'completed' ? 'text-gray-500 line-through' : '' }}">{{ $t->title }}</p>
                                <p class="text-xs text-gray-500">{{ $t->mandatory ? 'Mandatory' : 'Optional' }}{{ $t->completed_at ? ' · done by '.($t->completer?->name ?? '—').' on '.$t->completed_at->format('d M Y') : '' }}</p></div>
                            @if ($t->status !== 'completed' && $c->status === 'open')<form method="POST" action="{{ route('hr.offboarding.task', $t) }}">@csrf<x-hr.btn size="sm" variant="secondary">Mark done</x-hr.btn></form>@endif
                        </div>
                    @endforeach
                @endforeach
            </x-hr.card>
            @if ($assets->isNotEmpty())
                <x-hr.card title="Assets still held" flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Tag</th><th>Asset</th><th>Since</th></tr></thead><tbody>
                    @foreach ($assets as $a)<tr><td>{{ $a->asset?->tag }}</td><td>{{ $a->asset?->name }}</td><td>{{ hr_date($a->assigned_on) }}</td></tr>@endforeach
                </tbody></table></div><p class="border-t border-gray-100 px-5 py-3 text-xs text-gray-500">Return them on the <a class="fin-link" href="{{ route('hr.assets.index') }}">Assets page</a>; the matching clearance is ticked automatically.</p></x-hr.card>
            @endif
        </div>
        <div class="space-y-6">
            <x-hr.card title="Exit details">
                <form method="POST" action="{{ route('hr.offboarding.update', $c) }}" class="space-y-3">@csrf
                    <x-hr.field label="Exit interview notes" name="exit_interview" type="textarea" :value="$c->exit_interview" />
                    <x-hr.field label="Final settlement (TZS)" name="final_settlement" type="number" min="0" :value="$c->final_settlement" hint="Prepared by HR, verified and paid by Finance." />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="finance_verified" value="1" @checked($c->finance_verified) class="rounded border-gray-300 text-indigo-600"> Finance has verified the settlement</label>
                    @if ($c->status === 'open')<x-hr.btn variant="secondary" class="w-full">Save</x-hr.btn>@endif
                </form>
                @if ($c->reason)<p class="mt-4 border-t border-gray-100 pt-3 text-sm text-gray-600"><span class="text-xs text-gray-500">Reason</span><br>{{ $c->reason }}</p>@endif
            </x-hr.card>
            @if ($c->status === 'open')
                <x-hr.card title="Complete exit">
                    <form method="POST" action="{{ route('hr.offboarding.complete', $c) }}" class="space-y-3" data-confirm="Complete this exit? The person will be marked exited.">@csrf
                        @if ($openMandatory)<x-hr.field label="Exception note (HR Manager only)" name="exception_note" type="textarea" required hint="Why the exit closes with open clearances." />@endif
                        <x-hr.btn variant="danger" class="w-full">Complete exit</x-hr.btn>
                    </form>
                </x-hr.card>
            @else
                <x-hr.card title="Completed"><p class="text-sm text-gray-600">Closed {{ $c->completed_at?->format('d M Y H:i') }}.</p>@if ($c->exception_note)<p class="mt-2 text-sm text-amber-800">Exception: {{ $c->exception_note }}</p>@endif</x-hr.card>
            @endif
        </div>
    </div>
</x-hr.layout>
