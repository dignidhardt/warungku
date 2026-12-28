@foreach ($metrik as $baris)
    <article class="baris-dashboard" data-metrik="{{ $baris['kunci'] }}">
        <h3 class="judul-baris">{{ $baris['judul'] }}</h3>

        <div class="isi-dashboard">
            <div class="informasi-baris">
                <div class="baris-nilai">
                    <div class="nilai-besar {{ $baris['rupiah'] && $baris['nilai'] < 0 ? 'negatif' : '' }}">
                        {{ $baris['rupiah'] ? uang($baris['nilai']) : $baris['nilai'] }}
                    </div>
                    @if ($baris['info'] !== null)
                        <span class="tanda-info" tabindex="0" role="note"
                              aria-label="{{ $baris['info'] }}" data-info="{{ $baris['info'] }}">!</span>
                    @endif
                </div>
            </div>

            @include('partials.grafik-metrik', [
                'grafik' => $baris['grafik'],
                'judul' => $baris['judul'],
                'kunci' => $baris['kunci'],
                'bulan' => $bulanGrafik,
            ])
        </div>
    </article>
@endforeach

@push('skrip')
    <script>
        (function () {
            var MARGIN = { kiri: 46, kanan: 4, atas: 10, bawah: 18 };

            function gambarUlang(svg) {
                if (!svg) return;
                var w = svg.clientWidth;
                var h = svg.clientHeight;
                if (!w || !h) return;

                svg.setAttribute('viewBox', '0 0 ' + w + ' ' + h);

                var lebar = w - MARGIN.kiri - MARGIN.kanan;
                var tinggi = h - MARGIN.atas - MARGIN.bawah;
                var X = function (f) { return +(MARGIN.kiri + f * lebar).toFixed(2); };
                var Y = function (f) { return +(MARGIN.atas + f * tinggi).toFixed(2); };

                svg.querySelectorAll('.kisi-garis').forEach(function (el) {
                    var y = Y(parseFloat(el.dataset.y));
                    el.setAttribute('x1', MARGIN.kiri);
                    el.setAttribute('x2', w - MARGIN.kanan);
                    el.setAttribute('y1', y);
                    el.setAttribute('y2', y);
                });

                svg.querySelectorAll('.label-y').forEach(function (el) {
                    el.setAttribute('x', MARGIN.kiri - 5);
                    el.setAttribute('y', Y(parseFloat(el.dataset.y)) + 2.5);
                });

                var sumbu = svg.querySelector('.sumbu-x');
                if (sumbu) {
                    sumbu.setAttribute('x1', MARGIN.kiri);
                    sumbu.setAttribute('x2', w - MARGIN.kanan);
                    sumbu.setAttribute('y1', h - MARGIN.bawah);
                    sumbu.setAttribute('y2', h - MARGIN.bawah);
                }

                svg.querySelectorAll('.tick-x').forEach(function (el) {
                    var x = X(parseFloat(el.dataset.x));
                    el.setAttribute('x1', x);
                    el.setAttribute('x2', x);
                    el.setAttribute('y1', h - MARGIN.bawah);
                    el.setAttribute('y2', h - MARGIN.bawah + 3);
                });

                svg.querySelectorAll('.teks-x').forEach(function (el) {
                    el.setAttribute('x', X(parseFloat(el.dataset.x)));
                    el.setAttribute('y', h - 4);
                });

                svg.querySelectorAll('.segmen').forEach(function (el) {
                    el.setAttribute('x1', X(parseFloat(el.dataset.x1)));
                    el.setAttribute('y1', Y(parseFloat(el.dataset.y1)));
                    el.setAttribute('x2', X(parseFloat(el.dataset.x2)));
                    el.setAttribute('y2', Y(parseFloat(el.dataset.y2)));
                });

                svg.querySelectorAll('.titik').forEach(function (el) {
                    var x = X(parseFloat(el.dataset.x));
                    var y = Y(parseFloat(el.dataset.y));
                    el.setAttribute('x1', x);
                    el.setAttribute('x2', x);
                    el.setAttribute('y1', y);
                    el.setAttribute('y2', y);
                });
            }

            function gambarSemua() {
                document.querySelectorAll('.grafik-metrik').forEach(function (svg) {
                    if (!svg.closest('[hidden]')) {
                        gambarUlang(svg);
                    }
                });
            }

            var jadwal = null;
            window.addEventListener('resize', function () {
                if (jadwal) cancelAnimationFrame(jadwal);
                jadwal = requestAnimationFrame(gambarSemua);
            });

            gambarSemua();
        })();
    </script>
@endpush
