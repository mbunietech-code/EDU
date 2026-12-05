<x-layouts.admin title="Edit Product" header="Edit Product">

    <div class="max-w-3xl">
        <form method="POST" action="{{ route('admin.products.update', $product) }}" enctype="multipart/form-data" class="mbui-card p-6 space-y-5">
            @csrf
            @method('PUT')
            <div>
                <x-input-label for="name" value="Name" />
                <x-text-input id="name" class="mbui-input mt-1" type="text" name="name" :value="old('name', $product->name)" required />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="slug" value="Slug" />
                <x-text-input id="slug" class="mbui-input mt-1" type="text" name="slug" :value="old('slug', $product->slug)" required />
                <x-input-error :messages="$errors->get('slug')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="description" value="Description" />
                <textarea id="description" name="description" rows="4" class="mbui-input mt-1">{{ old('description', $product->description) }}</textarea>
                <x-input-error :messages="$errors->get('description')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="features" value="Features (one per line)" />
                <textarea id="features" name="features_list" rows="4" class="mbui-input mt-1" placeholder="Feature one&#10;Feature two">{{ old('features_list', is_array($product->features) ? implode("\n", $product->features) : '') }}</textarea>
                <x-input-error :messages="$errors->get('features')" class="mt-2" />
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <x-input-label for="price" value="Base price (TZS)" />
                    <x-text-input id="price" class="mbui-input mt-1" type="number" step="0.01" min="0" name="price" :value="old('price', $product->price)" required />
                    <x-input-error :messages="$errors->get('price')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="cost_price" value="Wholesale cost (TZS)" />
                    <x-text-input id="cost_price" class="mbui-input mt-1" type="number" step="0.01" min="0" name="cost_price" :value="old('cost_price', $product->cost_price)" required />
                    <p class="mt-1 text-xs text-gray-500">Example: sale 10,000 with cost 8,000 returns 8,000 to capital and leaves 2,000 profit.</p>
                    <x-input-error :messages="$errors->get('cost_price')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="status" value="Status" />
                    <select id="status" name="status" class="mbui-input mt-1">
                        @foreach (['draft', 'published', 'archived'] as $status)
                            <option value="{{ $status }}" @selected(old('status', $product->status) === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('status')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="type" value="Product type" />
                    <select id="type" name="type" class="mbui-input mt-1">
                        <option value="subscription" @selected(old('type', $product->type) === 'subscription')>Subscription (account access)</option>
                        <option value="software" @selected(old('type', $product->type) === 'software')>Software (product key + download)</option>
                        <option value="vpn" @selected(old('type', $product->type) === 'vpn')>Mbunie VPN (activated on vpn.mbuniehub.com)</option>
                    </select>
                    <x-input-error :messages="$errors->get('type')" class="mt-2" />
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <x-input-label for="software_version" value="Software version (optional)" />
                    <x-text-input id="software_version" class="mbui-input mt-1" type="text" name="software_version" :value="old('software_version', $product->software_version)" placeholder="v1.0" />
                    <x-input-error :messages="$errors->get('software_version')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="software_file" value="Software file (exe / zip / msi / rar / apk / dmg - leave empty to keep current)" />
                    @include('admin.partials.software-upload', ['route' => 'admin.software-files.chunked', 'pathName' => 'software_file_path', 'nameName' => 'software_filename', 'inputId' => 'software_file', 'current' => $product->software_filename])
                    <x-input-error :messages="$errors->get('software_file')" class="mt-2" />
                </div>
            </div>
            <div>
                <x-input-label for="software_key" value="Software key (shared)" />
                <textarea id="software_key" name="software_key" rows="2" class="mbui-input mt-1" placeholder="Paste the one key all buyers will receive. It is shown to a buyer only after their payment is approved.">{{ old('software_key', $product->software_key) }}</textarea>
                <x-input-error :messages="$errors->get('software_key')" class="mt-2" />
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <x-input-label for="image" value="Image (leave empty to keep current)" />
                    <input id="image" type="file" name="image" accept="image/*" class="mt-1 block w-full text-sm text-gray-500 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
                    <x-input-error :messages="$errors->get('image')" class="mt-2" />
                    @if ($product->image)
                        <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" class="mt-2 h-24 w-24 rounded-lg border border-gray-200 object-cover">
                    @endif
                </div>
                <div class="flex items-end pb-1">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Featured product
                    </label>
                </div>
            </div>
            @if (old('type', $product->type) !== 'vpn')
                @include('admin.products._plans', ['planRows' => \App\Services\ProductPlanService::formRows($product)])
            @else
                <p class="border-t border-gray-100 pt-5 text-xs text-gray-500">VPN plans come from Mbunie VPN → Plans and are copied here automatically.</p>
            @endif
            <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-5">
                <a href="{{ route('admin.products.index') }}" class="text-sm font-medium text-gray-600 hover:text-gray-900">Cancel</a>
                <x-mbui.button type="submit">Update product</x-mbui.button>
            </div>
        </form>
    </div>

</x-layouts.admin>