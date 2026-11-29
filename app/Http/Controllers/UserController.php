<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index()
    {
        return view('users.index', [
            'users' => User::where('warung_id', $this->warungAktif()->getKey())
                ->orderBy('role')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create()
    {
        $this->warungAktif();

        return view('users.create', ['user' => new User(['role' => User::ROLE_KASIR])]);
    }

    public function store(Request $request)
    {
        $warung = $this->warungAktif();
        $data = $this->validasi($request);

        // Eksplisit: jangan bergantung pada hook global `MilikWarung` saja.
        $data['warung_id'] = $warung->getKey();

        $user = User::create($data);

        return redirect()
            ->route('users.index')
            ->with('success', "Akun '{$user->name}' berhasil dibuat.");
    }

    public function edit(User $user)
    {
        $user = $this->userWarung($user);

        return view('users.edit', ['user' => $user]);
    }

    public function update(Request $request, User $user)
    {
        $user = $this->userWarung($user);
        $data = $this->validasi($request, $user);

        // Password hanya diubah kalau diisi; kalau kosong, jangan sentuh.
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        // Cegah admin menurunkan perannya sendiri lalu terkunci di luar panel
        // manajemen karyawan.
        if ($user->id === $request->user()->id && ($data['role'] ?? null) !== User::ROLE_ADMIN) {
            return back()
                ->withInput()
                ->with('error', 'Anda tidak bisa mengubah peran akun sendiri menjadi kasir.');
        }

        $user->update($data);

        return redirect()
            ->route('users.index')
            ->with('success', "Akun '{$user->name}' berhasil diperbarui.");
    }

    public function destroy(Request $request, User $user)
    {
        $warung = $this->warungAktif();
        $user = $this->userWarung($user);

        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Tidak bisa menghapus akun sendiri.');
        }

        // Jangan sampai tidak ada admin tersisa sama sekali.
        if ($user->isAdmin() && User::where('warung_id', $warung->getKey())
            ->where('role', User::ROLE_ADMIN)
            ->count() <= 1) {
            return back()->with('error', 'Minimal harus ada satu akun admin.');
        }

        $nama = $user->name;
        $user->delete();

        return redirect()
            ->route('users.index')
            ->with('success', "Akun '{$nama}' berhasil dihapus.");
    }

    /**
     * Warung panel aktif; 403 bila user tidak terikat warung.
     *
     * Kelola user SELALU ter-scope panel aktif, termasuk untuk pemilik
     * platform (warung_id NULL) — mereka boleh login ke panel mana pun, tetapi
     * hanya mengelola user warung panel itu, bukan lintas warung.
     */
    private function warungAktif(): \App\Models\Warung
    {
        abort_unless(currentWarung() !== null, 403, 'Tidak terikat warung.');

        return currentWarung();
    }

    /**
     * Pastikan user milik warung panel aktif. Model `User` disaring global
     * scope, tetapi route model binding bisa melewatkan id warung lain; cek
     * eksplisit di sini menutup celah itu dengan 404.
     */
    private function userWarung(User $user): User
    {
        $warung = $this->warungAktif();

        abort_unless(
            $user->warung_id !== null && (int) $user->warung_id === (int) $warung->getKey(),
            404
        );

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function validasi(Request $request, ?User $user = null): array
    {
        $sedangEdit = $user !== null;

        // Email dinormalkan ke huruf kecil SEBELUM divalidasi: aturan unique
        // lalu memeriksa nilai yang benar-benar akan disimpan, dan pencocokan
        // dengan login Google (yang membandingkan lowercase dua sisi) sama.
        if ($request->filled('email')) {
            $request->merge([
                'email' => mb_strtolower(trim((string) $request->input('email'))),
            ]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required', 'string', 'max:50', 'alpha_dash',
                // `username` adalah kolom NOT NULL + unique; tanpa aturan ini
                // penyimpanan gagal di level database.
                Rule::unique('users', 'username')->ignore($user?->id),
            ],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'password' => [
                $sedangEdit ? 'nullable' : 'required',
                'confirmed',
                Password::min(8),
            ],
            'role' => ['required', Rule::in([
                User::ROLE_ADMIN,
                User::ROLE_KASIR,
                User::ROLE_GUDANG,
            ])],
        ], [
            'username.unique' => 'Username ini sudah dipakai.',
            'username.alpha_dash' => 'Username hanya boleh huruf, angka, garis bawah, dan tanda hubung.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        return $data;
    }
}
