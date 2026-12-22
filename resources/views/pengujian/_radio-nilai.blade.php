{{-- Pilihan Ya/Tidak untuk satu skor 0/1. Param: nama, label, nilai (?int) --}}
<fieldset class="flex items-center gap-2 shrink-0">
    <legend class="sr-only">{{ $label }}</legend>
    <span class="text-gray-600" aria-hidden="true">{{ $label }}</span>
    @foreach ([1 => 'Ya', 0 => 'Tidak'] as $v => $teks)
        <label class="inline-flex items-center gap-1 rounded-lg border border-gray-300 px-2.5 py-1 cursor-pointer {{ $v
            ? 'has-[:checked]:bg-emerald-50 has-[:checked]:border-emerald-300 has-[:checked]:text-emerald-800'
            : 'has-[:checked]:bg-brand-50 has-[:checked]:border-brand-300 has-[:checked]:text-brand-800' }}">
            <input type="radio" name="{{ $nama }}" value="{{ $v }}" class="accent-brand-700" @checked($nilai === $v)>
            {{ $teks }}
        </label>
    @endforeach
</fieldset>
