<form action="{{ $action }}" method="GET" class="baris-filter filter-rentang {{ $tambahanKelas ?? '' }}">
    @foreach (($tersembunyi ?? []) as $nama => $nilai)
        @if ($nilai !== null && $nilai !== '')
            <input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">
        @endif
    @endforeach
    <div class="bidang bidang-tetap">
        <label for="dari">Dari</label>
        @include('partials.input-tanggal', ['id' => 'dari', 'name' => 'dari', 'value' => $dariInput])
    </div>
    <div class="pemisah-preset">
        <span class="garis-preset" aria-hidden="true"></span>
        <button type="submit" name="rentang" value="31-hari" class="tombol abu kecil">31 Hari</button>
        <button type="submit" name="rentang" value="bulan-ini" class="tombol abu kecil">Bulan ini</button>
        <button type="submit" name="rentang" value="hari-ini" class="tombol abu kecil">Hari ini</button>
        <button type="submit" name="rentang" value="minggu-ini" class="tombol abu kecil">Minggu ini</button>
        <button type="submit" name="rentang" value="7-hari" class="tombol abu kecil">7 Hari</button>
        <span class="garis-preset" aria-hidden="true"></span>
    </div>
    <div class="bidang bidang-tetap">
        <label for="sampai">Sampai</label>
        @include('partials.input-tanggal', ['id' => 'sampai', 'name' => 'sampai', 'value' => $sampaiInput])
    </div>
    <button type="submit" class="tombol tombol-lensa" aria-label="Tampilkan" title="Tampilkan"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg></button>
</form>
