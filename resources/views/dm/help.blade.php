<x-dm.layout title="Help">
    <x-dm.page-head title="Help & support" subtitle="How the Digital Marketing workspace works in this local build." />
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-dm.card title="Publishing lifecycle">
            <ol class="space-y-2 text-sm text-gray-700">
                <li><strong>1. Draft</strong> in Post Management or Content Studio (captions, briefs, hashtag sets).</li>
                <li><strong>2. Review</strong>: send for approval. Officers can never approve or publish.</li>
                <li><strong>3. Approved</strong>: the DMO approves. While one DMO runs everything, self-approval is allowed and logged.</li>
                <li><strong>4. Scheduled</strong>: pick a time (Africa/Dar_es_Salaam). Posts on the same channel must be at least the configured gap apart.</li>
                <li><strong>5. Published</strong>: post it on the platform, then record the live link. No social API is connected yet.</li>
                <li><strong>6. Measured</strong>: enter results or import a CSV in Analytics.</li>
            </ol>
            <p class="mt-3 text-xs text-gray-500">A scheduled post that is not marked published within the grace time becomes <em>Failed</em> with a critical alert, so nothing is silently lost.</p>
        </x-dm.card>
        <x-dm.card title="Money: who decides what">
            <ul class="space-y-2 text-sm text-gray-700">
                <li>Marketing plans budgets per campaign and month, records spend and approves it as marketing spend.</li>
                <li><strong>Finance authorises every payment.</strong> Budget requests and supplier bills are sent to the Finance system and tracked here.</li>
                <li>Reconcile spend with the Finance payment reference once paid.</li>
            </ul>
        </x-dm.card>
        <x-dm.card title="Personal data">
            <ul class="space-y-2 text-sm text-gray-700">
                <li>Leads need recorded consent before contact details are saved.</li>
                <li>Leads past their retention date can be anonymised; the anonymous record stays in reports.</li>
                <li>Only the DMO can export leads, and every export and lead view is in the audit log.</li>
            </ul>
        </x-dm.card>
        <x-dm.card title="CSV import format (Analytics)">
            <pre class="overflow-x-auto rounded-lg bg-gray-50 p-3 text-xs">date,channel,post,reach,impressions,engagements,clicks,conversions
2026-11-20,MbunieHub Instagram,POST-2026-0004,5200,8100,640,120,9</pre>
            <p class="mt-2 text-xs text-gray-500"><code>channel</code> is the account name, handle or id; <code>post</code> (optional) is the post reference.</p>
        </x-dm.card>
        <x-dm.card title="Report an issue">
            <p class="text-sm text-gray-700">This is a local test build. Write down the page, what you clicked and what you expected, and share it with the development team. Nothing here reaches the live site.</p>
        </x-dm.card>
    </div>
</x-dm.layout>
