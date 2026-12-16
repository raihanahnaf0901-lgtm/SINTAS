<?php

namespace App\Http\Controllers;

use App\Models\AdminAplikasi;
use App\Models\KelasMapel;
use App\Models\Sekolah;
use App\Models\Tugas;
use App\Models\Ujian;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AdminAplikasiController extends Controller
{
    private const int OTP_FAILURE_WINDOW_DAYS = 7;

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        return DB::transaction(function () use ($credentials): JsonResponse {
            $admin = AdminAplikasi::query()->lockForUpdate()->find(1);
            abort_unless($admin && strlen($credentials['password']) <= 72
                && Hash::check($credentials['password'], $admin->password)
                && $credentials['username'] === $admin->username, 401, 'Nama pengguna atau password tidak cocok.');

            $admin->tokens()->where('expires_at', '<=', now())->delete();
            $expiresAt = now()->addHours(8);
            $token = $admin->createToken('Panel admin SINTAS', ['admin_aplikasi'], $expiresAt);
            $this->recordAudit($admin, 'login', $admin->username);

            return response()->json(['token' => $token->plainTextToken, 'expires_at' => $expiresAt->toIso8601String()])
                ->header('Cache-Control', 'private, no-store');
        });
    }

    public function session(Request $request): JsonResponse
    {
        return response()->json(['username' => $request->user()->username, 'mode' => 'single']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Kamu sudah keluar.']);
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:72'],
            'password' => ['required', 'string', 'max:72', 'confirmed', 'different:current_password', Password::min(12)->mixedCase()->numbers()],
        ]);
        if (strlen($data['password']) > 72 || strlen($data['current_password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Gunakan password maksimal 72 byte.']);
        }

        DB::transaction(function () use ($request, $data): void {
            $admin = AdminAplikasi::query()->lockForUpdate()->findOrFail($request->user()->id);
            if (! Hash::check($data['current_password'], $admin->password)) {
                throw ValidationException::withMessages(['current_password' => 'Password saat ini tidak cocok.']);
            }
            $admin->update(['password' => $data['password']]);
            $admin->tokens()->delete();
            $this->recordAudit($admin, 'password_changed', $admin->username);
        });

        return response()->json(['message' => 'Password diperbarui. Masuk kembali dengan password baru.']);
    }

    public function overview(): JsonResponse
    {
        $accounts = User::query()->whereIn('role', ['guru', 'siswa']);

        return response()->json([
            'schools' => Sekolah::query()->count(),
            'teachers' => (clone $accounts)->where('role', 'guru')->count(),
            'students' => (clone $accounts)->where('role', 'siswa')->count(),
            'classes' => KelasMapel::query()->where('status', 'aktif')->count(),
            'pending' => $accounts->where(function (Builder $query): void {
                $query->where('status', 'pending')->orWhereNull('email_verified_at');
            })->where('status', '!=', 'nonaktif')->count(),
            'otp_failures' => DB::table('otp_delivery_events')->where('status', 'failed')->where('created_at', '>=', now()->subDays(self::OTP_FAILURE_WINDOW_DAYS))->count(),
            'recent' => DB::table('admin_audit_logs')->select('id', 'action', 'target', 'created_at')->latest('id')->limit(5)->get(),
        ]);
    }

    public function schools(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $search = $data['q'] ?? '';
        $schools = Sekolah::query()
            ->select('id', 'nama_sekolah', 'npsn', 'alamat', 'status', 'admin_guru_id')
            ->with('admin:id,nama_lengkap')
            ->withCount('kelasMapel')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->whereLike('nama_sekolah', '%'.$search.'%')->orWhereLike('npsn', '%'.$search.'%');
            }))
            ->orderBy('nama_sekolah')->orderBy('id')->paginate(15);

        return response()->json($schools);
    }

    public function updateSchool(Request $request, Sekolah $school): JsonResponse
    {
        $data = $request->validate([
            'nama_sekolah' => ['required', 'string', 'max:255'],
            'npsn' => ['required', 'digits:8', Rule::unique('sekolah', 'npsn')->ignore($school)],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $school, $data): void {
            $record = Sekolah::query()->lockForUpdate()->findOrFail($school->id);
            $record->fill(Arr::except($data, 'reason'));
            if ($record->isDirty()) {
                $record->save();
                $this->recordAudit($request->user(), 'school_updated', 'Sekolah #'.$school->id, $data['reason']);
            }
        });

        return response()->json(['message' => 'Identitas sekolah diperbarui.']);
    }

    public function users(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'role' => ['nullable', Rule::in(['guru', 'siswa'])],
            'status' => ['nullable', Rule::in(['aktif', 'pending', 'nonaktif'])], 'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $search = $data['q'] ?? '';
        $users = User::query()->select('id', 'name', 'email', 'role', 'status', 'email_verified_at')
            ->whereIn('role', ['guru', 'siswa'])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->whereLike('name', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%');
            }))
            ->when($data['role'] ?? null, fn (Builder $query, string $role) => $query->where('role', $role))
            ->when($data['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest('id')->paginate(15);

        return response()->json($users);
    }

    public function updateUser(Request $request, User $account): JsonResponse
    {
        abort_unless(in_array($account->role, ['guru', 'siswa'], true), 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        DB::transaction(function () use ($request, $account, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($account->id);
            if ($data['status'] === 'aktif' && $user->email_verified_at === null) {
                throw ValidationException::withMessages(['status' => 'Akun harus menyelesaikan verifikasi email sebelum diaktifkan.']);
            }
            if ($user->status !== $data['status']) {
                $user->status = $data['status'];
                $user->setRememberToken(null);
                $user->save();
                if ($data['status'] === 'nonaktif' && config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
                }
                $this->recordAudit($request->user(), $data['status'] === 'aktif' ? 'user_activated' : 'user_suspended', 'Akun #'.$user->id, $data['reason']);
            }
        });

        return response()->json(['message' => 'Status akun diperbarui.']);
    }

    public function otp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['accepted', 'failed'])],
            'days' => ['nullable', Rule::in([self::OTP_FAILURE_WINDOW_DAYS])],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $search = $data['q'] ?? '';

        return response()->json(DB::table('otp_delivery_events')
            ->when($data['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($data['days'] ?? null, fn ($query, $days) => $query->where('created_at', '>=', now()->subDays((int) $days)))
            ->when($search !== '', fn ($query) => $query->whereLike('recipient_domain', '%'.$search.'%'))
            ->latest('id')->paginate(15));
    }

    public function activity(Request $request): JsonResponse
    {
        $data = $request->validate([
            'school' => ['nullable', 'integer', 'exists:sekolah,id'], 'days' => ['nullable', Rule::in([7, 30, 90])],
        ]);
        $since = now()->startOfDay()->subDays((int) ($data['days'] ?? 30) - 1);
        $classes = KelasMapel::query()->when($data['school'] ?? null, fn (Builder $query, int|string $school) => $query->where('sekolah_id', $school));
        $taskQuery = Tugas::query()->whereIn('kelas_mapel_id', (clone $classes)->select('id'))->where('created_at', '>=', $since);
        $examQuery = Ujian::query()->whereIn('kelas_mapel_id', (clone $classes)->select('id'))->where('created_at', '>=', $since);

        return response()->json([
            'schools' => Sekolah::query()->orderBy('nama_sekolah')->get(['id', 'nama_sekolah']),
            'classes' => $classes->where('created_at', '>=', $since)->count(),
            'tasks' => $taskQuery->count(), 'exams' => $examQuery->count(), 'since' => $since->toDateString(),
        ]);
    }

    public function audit(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $search = $data['q'] ?? '';

        return response()->json(DB::table('admin_audit_logs as log')->join('admin_aplikasi as admin', 'log.admin_id', '=', 'admin.id')
            ->select('log.id', 'log.action', 'log.target', 'log.reason', 'log.created_at', 'admin.username')
            ->when($search !== '', fn ($query) => $query->whereLike('log.target', '%'.$search.'%'))
            ->latest('log.id')->paginate(15));
    }

    private function recordAudit(AdminAplikasi $admin, string $action, string $target, ?string $reason = null): void
    {
        DB::table('admin_audit_logs')->insert([
            'admin_id' => $admin->id, 'action' => $action, 'target' => $target, 'reason' => $reason, 'created_at' => now(),
        ]);
    }
}
