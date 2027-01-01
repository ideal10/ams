{{-- What the last step did. Needs $status (may be null). --}}
@if ($status)
    <p role="status" class="mb-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ $status }}</p>
@endif
