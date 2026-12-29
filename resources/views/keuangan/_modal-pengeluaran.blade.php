<div class="modal-latar" id="modal-pengeluaran"{{ $errors->any() && $jenisBukuKas === 'pengeluaran' ? '' : ' hidden' }}>
        <div class="modal-kotak" role="dialog" aria-modal="true" aria-labelledby="judul-modal-pengeluaran">
            <div class="modal-kepala">
                <h3 id="judul-modal-pengeluaran">Simpan Pengeluaran</h3>
                <button type="button" class="modal-tutup" id="btn-tutup-pengeluaran" aria-label="Tutup">&times;</button>
            </div>

            <form id="form-pengeluaran" action="{{ route('stok.pengeluaran.simpan') }}" method="POST">
                @csrf

                <div class="bidang">
                    <label for="kategori_id">Kategori</label>
                    <select id="kategori_id" name="kategori_id" required>
                        <option value=""></option>
                        @foreach ($kategoriPengeluaran as $k)
                            <option value="{{ $k->id }}" @selected((int) old('kategori_id') === $k->id)>
                                {{ $k->nama }}{{ $k->adalah_prive ? ' (Prive)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="bidang">
                    <label for="keterangan-pengeluaran">Keterangan</label>
                    <input type="text" id="keterangan-pengeluaran" name="keterangan"
                           placeholder="Opsional, mis. listrik bulan ini" value="{{ old('keterangan') }}">
                </div>

                <div class="bidang">
                    <label for="tanggal-pengeluaran">Tanggal</label>
                    @include('partials.input-tanggal', ['id' => 'tanggal-pengeluaran', 'name' => 'tanggal', 'value' => now()->toDateString(), 'required' => true])
                </div>

                <div class="bidang">
                    <label for="jumlah-pengeluaran">Jumlah (Rp)</label>
                    <input type="text" id="jumlah-pengeluaran" inputmode="numeric" autocomplete="off"
                           placeholder="Rp." data-rupiah-bulat data-rupiah-asli="jumlah"
                           value="{{ old('jumlah') ? 'Rp.' . number_format((int) old('jumlah'), 0, ',', '.') : '' }}">
                    <input type="hidden" name="jumlah" data-rupiah-tujuan="jumlah" value="{{ old('jumlah') }}">
                </div>

                <div class="modal-aksi">
                    <button type="button" class="tombol abu" id="btn-batal-pengeluaran">Batal</button>
                    <button type="submit" class="tombol" aria-label="Simpan Pengeluaran" title="Simpan Pengeluaran">Simpan</button>
                </div>
            </form>
        </div>
    </div>
