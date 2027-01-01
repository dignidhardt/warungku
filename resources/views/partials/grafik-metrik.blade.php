@php
    $grafik = $grafik ?? [];
    $lebarSv = 320;
    $tinggiSv = 96;
    $kiriSv = 46;
    $kananSv = 4;
    $atasSv = 10;
    $bawahSv = 18;
    $lebarPlot = $lebarSv - $kiriSv - $kananSv;
    $tinggiPlot = $tinggiSv - $atasSv - $bawahSv;
    $xPx = fn ($f) => round($kiriSv + $f * $lebarPlot, 2);
    $yPx = fn ($f) => round($atasSv + $f * $tinggiPlot, 2);
    $labelY = $grafik['label_y'] ?? [];
    $segmen = $grafik['segmen'] ?? [];
    $titik = $grafik['titik'] ?? [];
@endphp
<svg class="grafik-metrik" data-metrik="{{ $kunci }}" data-bulan="{{ $bulan }}" viewBox="0 0 {{ $lebarSv }} {{ $tinggiSv }}" preserveAspectRatio="none" role="img" aria-label="Grafik {{ $judul }} {{ $bulan }}">
    <title>Grafik {{ $judul }} — {{ $bulan }}</title>

    <g class="kisi-y" aria-hidden="true">
        @foreach ($labelY as $label)
            <line class="kisi-garis" x1="{{ $kiriSv }}" x2="{{ $lebarSv - $kananSv }}" y1="{{ $yPx($label['persen']) }}" y2="{{ $yPx($label['persen']) }}" data-y="{{ $label['persen'] / 100 }}"></line>
            <text class="label-y" x="{{ $kiriSv - 5 }}" y="{{ $yPx($label['persen']) + 2.5 }}" text-anchor="end" data-y="{{ $label['persen'] / 100 }}">{{ $label['teks'] }}</text>
        @endforeach
    </g>

    <line class="sumbu-x" x1="{{ $kiriSv }}" x2="{{ $lebarSv - $kananSv }}" y1="{{ $tinggiSv - $bawahSv }}" y2="{{ $tinggiSv - $bawahSv }}" aria-hidden="true"></line>

    <g class="label-x" aria-hidden="true">
        @if (!empty($grafik['label_x']))
            @foreach ($grafik['label_x'] as $labelX)
                <line class="tick-x" x1="{{ $xPx($labelX['x']) }}" x2="{{ $xPx($labelX['x']) }}" y1="{{ $tinggiSv - $bawahSv }}" y2="{{ $tinggiSv - $bawahSv + 3 }}" data-x="{{ $labelX['x'] }}"></line>
                <text class="teks-x" x="{{ $xPx($labelX['x']) }}" y="{{ $tinggiSv - 4 }}" text-anchor="middle" data-x="{{ $labelX['x'] }}">{{ $labelX['teks'] }}</text>
            @endforeach
        @else
            @for ($hari = 1; $hari <= 31; $hari++)
                @php $fX = ($hari - 0.5) / 31; @endphp
                <line class="tick-x" x1="{{ $xPx($fX) }}" x2="{{ $xPx($fX) }}" y1="{{ $tinggiSv - $bawahSv }}" y2="{{ $tinggiSv - $bawahSv + 3 }}" data-x="{{ $fX }}"></line>
                <text class="teks-x" x="{{ $xPx($fX) }}" y="{{ $tinggiSv - 4 }}" text-anchor="middle" data-x="{{ $fX }}">{{ $hari }}</text>
            @endfor
        @endif
    </g>

    <g class="lapis-segmen" aria-hidden="true">
        @foreach ($segmen as $s)
            <line class="{{ $s['kelas'] }} segmen" x1="{{ $xPx($s['x1']) }}" y1="{{ $yPx($s['y1']) }}" x2="{{ $xPx($s['x2']) }}" y2="{{ $yPx($s['y2']) }}" data-x1="{{ $s['x1'] }}" data-y1="{{ $s['y1'] }}" data-x2="{{ $s['x2'] }}" data-y2="{{ $s['y2'] }}"></line>
        @endforeach
    </g>

    <g class="lapis-titik" aria-hidden="true">
        @foreach ($titik as $t)
            <line class="{{ $t['kelas'] }} titik" x1="{{ $xPx($t['x']) }}" x2="{{ $xPx($t['x']) }}" y1="{{ $yPx($t['y']) }}" y2="{{ $yPx($t['y']) }}" data-x="{{ $t['x'] }}" data-y="{{ $t['y'] }}" data-hari="{{ $t['hari'] ?? $t['tanggal'] ?? '' }}"></line>
        @endforeach
    </g>
</svg>
