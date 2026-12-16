<?php

namespace App\Http\Controllers;

use App\Models\KelasMapel;
use App\Models\KontenKelas;
use App\Services\AcademicAccess;
use App\Services\AcademicNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class KontenKelasController extends Controller
{
    public function index(Request $request, KelasMapel $kelasMapel): JsonResponse
    {
        Gate::authorize('view', $kelasMapel);
        $jenis = $request->route('jenis');
        $canManage = $request->user()->can('manageAcademic', $kelasMapel);
        $canManageOwn = $jenis === 'pengumuman' && $request->user()->can('createAnnouncement', $kelasMapel);
        $guruId = $request->user()->guru?->id;
        $result = $this->query($kelasMapel, $jenis)->with('guru:id,nama_lengkap')->latest('id')->paginate(20);
        $result->through(function (KontenKelas $item) use ($canManage, $canManageOwn, $guruId): array {
            $editable = $canManage || ($canManageOwn && $item->guru_id === $guruId);

            return [...$item->toArray(), 'can_update' => $editable, 'can_delete' => $editable];
        });

        return response()->json(['data' => $result]);
    }

    public function store(Request $request, KelasMapel $kelasMapel, AcademicAccess $access, AcademicNotification $notification): JsonResponse
    {
        $jenis = $request->route('jenis');
        $ability = $this->writeAbility($jenis);
        Gate::authorize($ability, $kelasMapel);
        $data = $this->validateContent($request);
        $item = $access->write($kelasMapel, function (KelasMapel $kelas) use ($request, $notification, $jenis, $data): KontenKelas {
            $item = KontenKelas::query()->create([
                ...$data, 'kelas_mapel_id' => $kelas->id, 'jenis' => $jenis, 'guru_id' => $request->user()->guru->id,
            ]);
            if ($jenis === 'pengumuman') {
                $notification->kelas($kelas, 'Pengumuman kelas', $item->judul, $jenis, ['konten_id' => $item->id]);
            }

            return $item;
        }, $ability);

        return response()->json(['data' => $item->load('guru:id,nama_lengkap')], 201);
    }

    public function update(Request $request, KelasMapel $kelasMapel, int $konten, AcademicAccess $access): JsonResponse
    {
        $jenis = $request->route('jenis');
        $ability = $this->writeAbility($jenis);
        Gate::authorize($ability, $kelasMapel);
        $data = $this->validateContent($request);
        $item = $access->write($kelasMapel, function (KelasMapel $kelas) use ($request, $jenis, $konten, $data): KontenKelas {
            $item = $this->query($kelas, $jenis)->lockForUpdate()->findOrFail($konten);
            $this->ensureCanEdit($request, $kelas, $item);
            $item->update($data);

            return $item;
        }, $ability);

        return response()->json(['data' => $item->load('guru:id,nama_lengkap')]);
    }

    public function destroy(Request $request, KelasMapel $kelasMapel, int $konten, AcademicAccess $access): JsonResponse
    {
        $jenis = $request->route('jenis');
        $access->write($kelasMapel, function (KelasMapel $kelas) use ($request, $jenis, $konten): void {
            $item = $this->query($kelas, $jenis)->lockForUpdate()->findOrFail($konten);
            $this->ensureCanEdit($request, $kelas, $item);
            $item->delete();
        }, $this->writeAbility($jenis));

        return response()->json(['message' => 'Konten telah dihapus dari kelas.']);
    }

    private function query(KelasMapel $kelas, string $jenis): Builder
    {
        return KontenKelas::query()->where('kelas_mapel_id', $kelas->id)->where('jenis', $jenis);
    }

    private function writeAbility(string $jenis): string
    {
        return $jenis === 'pengumuman' ? 'createAnnouncement' : 'manageAcademic';
    }

    private function ensureCanEdit(Request $request, KelasMapel $kelas, KontenKelas $item): void
    {
        abort_unless($request->user()->can('manageAcademic', $kelas) || $item->guru_id === $request->user()->guru?->id, 403);
    }

    /** @return array{judul: string, isi: string, tautan?: string|null} */
    private function validateContent(Request $request): array
    {
        return $request->validate([
            'judul' => ['required', 'string', 'max:255'],
            'isi' => ['required', 'string', 'max:20000'],
            'tautan' => ['nullable', 'string', 'max:2048', 'url:https'],
        ]);
    }
}
