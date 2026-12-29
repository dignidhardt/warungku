<div class="modal-latar" id="modal-pemasukan"{{ $errors->any() && $jenisBukuKas === 'pemasukan' ? '' : ' hidden' }}>
        <div class="modal-kotak" role="dialog" aria-modal="true" aria-labelledby="judul-modal-pemasukan">
            <div class="modal-kepala">
                <h3 id="judul-modal-pemasukan">Simpan Pemasukan</h3>
                <button type="button" class="modal-tutup" id="btn-tutup-pemasukan" aria-label="Tutup">&times;</button>
            </div>

            <form id="form-pemasukan" action="{{ route('stok.pemasukan.simpan') }}" method="POST">
                @csrf

                <div class="bidang">
                    <label for="kategori-pemasukan">Kategori</label>
                    <select id="kategori-pemasukan" name="kategori_id" required>
                        <option value=""></option>
                        @foreach ($kategoriPemasukan as $k)
                            <option value="{{ $k->id }}" @selected((int) old('kategori_id') === $k->id)>
                                {{ $k->nama }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="bidang">
                    <label for="keterangan-pemasukan">Keterangan</label>
                    <input type="text" id="keterangan-pemasukan" name="keterangan"
                           placeholder="Opsional" value="{{ old('keterangan') }}">
                </div>

                <div class="bidang">
                    <label for="tanggal-pemasukan">Tanggal</label>
                    @include('partials.input-tanggal', ['id' => 'tanggal-pemasukan', 'name' => 'tanggal', 'value' => now()->toDateString(), 'required' => true])
                </div>

                <div class="bidang">
                    <label for="jumlah-pemasukan">Jumlah (Rp)</label>
                    <input type="text" id="jumlah-pemasukan" inputmode="numeric" autocomplete="off"
                           placeholder="Rp." data-rupiah-bulat data-rupiah-asli="jumlah"
                           value="{{ old('jumlah') ? 'Rp.' . number_format((int) old('jumlah'), 0, ',', '.') : '' }}">
                    <input type="hidden" name="jumlah" data-rupiah-tujuan="jumlah" value="{{ old('jumlah') }}">
                </div>

                <div class="modal-aksi">
                    <button type="button" class="tombol abu" id="btn-batal-pemasukan">Batal</button>
                    <button type="submit" class="tombol" aria-label="Simpan Pemasukan" title="Simpan Pemasukan">Simpan</button>
                </div>
            </form>
        </div>
    </div>
