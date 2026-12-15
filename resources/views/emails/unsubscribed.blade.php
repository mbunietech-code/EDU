<x-layouts.public title="Email preferences">
    <section class="mbui-container flex min-h-[60vh] items-center justify-center py-16">
        <div class="mbui-card w-full max-w-md p-6 text-center sm:p-8">
            <h1 class="mbui-title">Email preferences</h1>
            @if ($done)
                <p class="mt-3 text-sm text-gray-600">You will no longer get these emails from {{ config('app.name') }}. Messages about your orders and account still arrive.</p>
            @else
                <p class="mt-3 text-sm text-gray-600">Stop receiving news and offers from {{ config('app.name') }}?</p>
                <form method="POST" action="{{ $url }}" class="mt-5">
                    @csrf
                    <x-mbui.button type="submit">Yes, stop the emails</x-mbui.button>
                </form>
            @endif
        </div>
    </section>
</x-layouts.public>
