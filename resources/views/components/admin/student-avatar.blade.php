{{--
    A student's face next to their name: the real photo (tap → full screen via
    the shared viewer in layout/admin) or, with no photo, their initials.

    <x-admin.student-avatar :student="$student" />                 36px
    <x-admin.student-avatar :student="$student" size="md" />       44px
    <x-admin.student-avatar :student="$student" :zoom="false" />   plain, not tappable (e.g. inside a card that is itself a button)

    Styles (.sa) live in x-admin.photo-lightbox so no Tailwind rebuild is needed.
--}}
@props(['student' => null, 'size' => 'sm', 'zoom' => true])

@php
    $name = $student?->full_name ?? 'Student';
    $url = $student?->photo ? \App\Helpers\StorageHelper::url($student->photo) : null;
    $initials = $student
        ? strtoupper(substr($student->first_name, 0, 1).substr($student->last_name, 0, 1))
        : '?';
@endphp

@if ($url && $zoom)
    <button type="button" class="sa sa-{{ $size }} photo-zoom-btn" data-photo-zoom="{{ $url }}"
        data-caption="{{ $name }}" aria-label="View {{ $name }}'s photo full screen">
        <img src="{{ $url }}" alt="{{ $name }}" loading="lazy" decoding="async" />
    </button>
@elseif ($url)
    <span class="sa sa-{{ $size }}"><img src="{{ $url }}" alt="{{ $name }}" loading="lazy" decoding="async" /></span>
@else
    <span class="sa sa-{{ $size }}" aria-hidden="true">{{ $initials }}</span>
@endif
