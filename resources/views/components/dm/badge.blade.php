@props(['status' => null, 'label' => null])
@php
    $s = (string) $status;
    $map = [
        'emerald' => ['approved', 'posted', 'paid', 'active', 'released', 'matched', 'filed', 'accepted', 'converted', 'closed_ok', 'published', 'won', 'done', 'connected', 'reconciled', 'positive'],
        'indigo' => ['issued', 'submitted', 'open', 'sent', 'scheduled_ok', 'new', 'in_review'],
        'sky' => ['partially_paid', 'reviewed', 'verified', 'partially_received', 'received', 'billed', 'ordered', 'contacted', 'qualified', 'assigned', 'doing', 'manual', 'proposal'],
        'amber' => ['pending_approval', 'pending', 'scheduled', 'unmatched', 'prepared', 'due_soon', 'legacy', 'paused', 'review', 'recorded', 'todo_soon', 'normal'],
        'orange' => ['returned', 'investigating', 'escalated', 'changes_requested', 'needs_reconnect'],
        'red' => ['rejected', 'overdue', 'high', 'failed', 'declined', 'danger', 'negative', 'suspended', 'expired'],
        'gray' => ['draft', 'void', 'reversed', 'closed', 'excluded', 'superseded', 'cancelled', 'logged', 'inactive', 'resolved', 'low', 'medium', 'lost', 'archived', 'disconnected', 'todo', 'neutral'],
    ];
    $tone = 'gray';
    foreach ($map as $t => $list) {
        if (in_array($s, $list, true)) { $tone = $t; break; }
    }
    $classes = [
        'emerald' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'indigo' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
        'sky' => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-600/25',
        'orange' => 'bg-orange-50 text-orange-700 ring-orange-600/20',
        'red' => 'bg-red-50 text-red-700 ring-red-600/20',
        'gray' => 'bg-gray-100 text-gray-700 ring-gray-500/20',
    ][$tone];
    $text = $label ?? ucfirst(str_replace('_', ' ', $s === 'pending_approval' ? 'awaiting approval' : $s));
@endphp
<span {{ $attributes->merge(['class' => "inline-flex items-center whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset $classes"]) }}>{{ $text }}</span>
