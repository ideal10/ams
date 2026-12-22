{{-- A field's validation message. Needs $field. --}}
@error($field)
    <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p>
@enderror
