@php $nilaiTanggal = old($name, $value ?? ''); @endphp
<span class="tanggal-field">
    <span class="tanggal-ikon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true">
            <rect x="3" y="4" width="18" height="18" rx="2"></rect>
            <line x1="16" y1="2" x2="16" y2="6"></line>
            <line x1="8" y1="2" x2="8" y2="6"></line>
            <line x1="3" y1="10" x2="21" y2="10"></line>
        </svg>
    </span>
    <input type="text" class="tanggal-tampil" readonly tabindex="-1" inputmode="none" aria-hidden="true">
    <input type="date" id="{{ $id }}" name="{{ $name }}" value="{{ $nilaiTanggal }}" class="tanggal-asli" @if (! empty($required)) required @endif>
</span>
