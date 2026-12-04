<?php

namespace App\Http\Controllers;

use App\Models\Identification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class FarmerController extends Controller
{
    public function index()
    {
        return view('petani.index', [
            'farmers' => User::where('role', 'petani')->orderBy('name')->orderBy('id')->paginate(15),
        ]);
    }

    public function create()
    {
        return view('petani.form', ['farmer' => new User]);
    }

    public function store(Request $request)
    {
        $farmer = new User($this->validated($request));
        $farmer->role = 'petani';
        $farmer->save();

        return redirect()->route('petani.index')->with('status', 'Akun petani berhasil dibuat.');
    }

    public function edit(User $farmer)
    {
        abort_unless($farmer->role === 'petani', 404);

        return view('petani.form', compact('farmer'));
    }

    public function update(Request $request, User $farmer)
    {
        abort_unless($farmer->role === 'petani', 404);
        $data = $this->validated($request, $farmer);
        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $farmer->setRememberToken(null);
        }
        $farmer->fill($data);
        if ($farmer->isDirty('email')) {
            $farmer->email_verified_at = null;
        }
        $farmer->save();

        return redirect()->route('petani.index')->with('status', 'Akun petani berhasil diperbarui.');
    }

    public function destroy(User $farmer)
    {
        abort_unless($farmer->role === 'petani', 404);
        $paths = DB::transaction(function () use ($farmer) {
            $farmer = User::whereKey($farmer->id)->where('role', 'petani')->lockForUpdate()->firstOrFail();
            $paths = Identification::where('user_id', $farmer->id)->pluck('image_path')->all();
            $farmer->delete();

            return $paths;
        });
        Storage::disk('local')->delete($paths);

        return redirect()->route('petani.index')->with('status', 'Akun petani berhasil dihapus.');
    }

    private function validated(Request $request, ?User $farmer = null): array
    {
        $email = Rule::unique('users');
        if ($farmer) {
            $email->ignore($farmer);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', $email],
            'password' => [$farmer ? 'nullable' : 'required', 'confirmed', Password::defaults(), 'max:72'],
        ], [], ['name' => 'nama', 'password' => 'kata sandi']);
    }
}
