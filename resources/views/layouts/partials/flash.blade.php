@if(session('success'))
    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-start gap-2" x-data="{ show: true }" x-show="show">
        <x-icon name="check-circle" class="w-5 h-5 mt-0.5 text-emerald-600"/>
        <div class="flex-1">{{ session('success') }}</div>
        <button @click="show = false" class="text-emerald-600 hover:text-emerald-800"><x-icon name="x" class="w-4 h-4"/></button>
    </div>
@endif
@if(session('error'))
    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 flex items-start gap-2" x-data="{ show: true }" x-show="show">
        <x-icon name="exclamation" class="w-5 h-5 mt-0.5 text-rose-600"/>
        <div class="flex-1">{{ session('error') }}</div>
        <button @click="show = false" class="text-rose-600 hover:text-rose-800"><x-icon name="x" class="w-4 h-4"/></button>
    </div>
@endif
@if(session('warning'))
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 flex items-start gap-2">
        <x-icon name="exclamation" class="w-5 h-5 mt-0.5 text-amber-600"/>
        <div class="flex-1">{{ session('warning') }}</div>
    </div>
@endif
@if($errors->any())
    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        <div class="font-semibold mb-1">{{ __('Please fix the following:') }}</div>
        <ul class="list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif
