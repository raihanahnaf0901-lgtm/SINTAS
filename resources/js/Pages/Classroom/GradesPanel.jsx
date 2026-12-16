import { Button, EmptyState, Field, LoadingState, Notice, Pager, formatDate, useApiData, useApiForm } from '@/Components/AcademicUI';
import Icon from '@/Components/Icon';
import { useState } from 'react';

export function RecordChoice({ label, path, selected, onChange, error, members = false }) {
    const [page, setPage] = useState(1);
    const result = useApiData(`${path}?page=${page}`);
    const records = (result.data?.data?.data ?? []).filter((record) => !members || record.status === 'diterima');
    const options = records.map((record) => members ? { id: record.siswa_id, label: `${record.siswa.nama_lengkap} · ${record.siswa.nis ?? 'NIS belum diisi'}` } : { id: record.id, label: record.judul });
    if (selected && !options.some((option) => String(option.id) === String(selected.id))) options.unshift(selected);

    return <div className="space-y-2">
        <Field label={label} error={error}>
            <select className="input" required value={selected?.id ?? ''} onChange={(event) => onChange(options.find((option) => String(option.id) === event.target.value) ?? null)} disabled={result.loading || Boolean(result.error)}>
                <option value="">{result.loading ? 'Memuat pilihan...' : `Pilih ${label.toLowerCase()}`}</option>
                {options.map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}
            </select>
        </Field>
        {result.error && <div className="space-y-2"><Notice message={result.error} /><Button variant="secondary" onClick={result.reload}>Coba lagi</Button></div>}
        {!result.loading && !result.error && records.length === 0 && <p className="text-xs text-slate-500">{members ? 'Tidak ada siswa berstatus diterima pada halaman ini.' : 'Belum ada aktivitas pada halaman ini.'}</p>}
        <Pager meta={result.data?.data} onPage={setPage} />
    </div>;
}

export function GradeSummary({ grade, componentLabel = 'tugas' }) {
    const hasGrade = grade?.nilai !== null && grade?.nilai !== undefined;
    return <section aria-label="Penilaian" className="flex flex-col gap-2 rounded-xl bg-teal-50 p-4">
        <h4 className="text-sm font-bold text-teal-900">Penilaian</h4>
        {hasGrade ? <>
            <p className="text-2xl font-extrabold text-teal-800">{Number(grade.nilai).toLocaleString('id-ID', { maximumFractionDigits: 2 })}<span className="ml-1 text-sm font-medium text-teal-700">/ 100</span></p>
            {grade.catatan && <p className="whitespace-pre-wrap break-words text-sm text-teal-900">{grade.catatan}</p>}
            <p className="text-xs text-teal-700">{grade.penilai?.nama_lengkap ? `Dinilai oleh ${grade.penilai.nama_lengkap}. ` : ''}{grade.dinilai_at ? `Diperbarui ${formatDate(grade.dinilai_at, true)}.` : ''}</p>
            <p className="text-xs leading-5 text-teal-700">Nilai ini masuk komponen {componentLabel} pada rekap kelas jika guru menggunakan metode rata-rata.</p>
        </> : <p className="text-sm text-teal-800">Menunggu penilaian guru.</p>}
    </section>;
}

export function SubmittedFileLink({ submission }) {
    if (!submission?.has_file) return null;
    return <a href={`/api/v1/pengumpulan/${submission.id}/file`} className="inline-flex self-start items-center gap-2 text-sm font-semibold text-slate-600 hover:underline" download><Icon name="clipboard" className="h-4 w-4" />Periksa berkas tugas</a>;
}

export function gradePayload({ kind, student, activity, data }) {
    return { siswa_id: student.id, [`${kind}_id`]: activity.id, nilai: data.nilai, catatan: data.catatan };
}

export function GradeEditor({ base, grade, target, onCancel, onSaved }) {
    const [kind, setKind] = useState(target?.kind ?? (grade?.ujian_id ? 'ujian' : 'tugas'));
    const [student, setStudent] = useState(target?.student ?? (grade ? { id: grade.siswa_id, label: grade.siswa?.nama_lengkap ?? 'Siswa' } : null));
    const [activity, setActivity] = useState(target?.activity ?? (grade ? { id: grade.tugas_id ?? grade.ujian_id, label: grade.tugas?.judul ?? grade.ujian?.judul ?? 'Aktivitas' } : null));
    const form = useApiForm({ nilai: grade?.nilai ?? '', catatan: grade?.catatan ?? '' });

    async function save(event) {
        event.preventDefault();
        if (!student || !activity) return;
        const result = await form.submit('put', `${base}/penilaian`, gradePayload({ kind, student, activity, data: form.data }));
        if (result) onSaved();
    }

    return <form onSubmit={save} className="surface space-y-5 p-5 sm:p-6">
        <div><h3 className="text-base font-bold text-slate-900">{grade ? 'Edit nilai' : 'Tambahkan nilai'}</h3><p className="mt-1 text-sm text-slate-500">Nilai untuk satu tugas atau ujian. Siswa akan mendapat pemberitahuan setelah nilai disimpan.</p>{!grade && <p className="mt-2 text-xs leading-6 text-slate-500">Jika siswa sudah memiliki nilai untuk aktivitas yang dipilih, nilai tersebut akan diperbarui.</p>}</div>
        <Notice message={form.errors._general} />
        <fieldset disabled={form.processing} className="space-y-5 disabled:opacity-60">
            {grade || target ? <div className="rounded-xl bg-slate-50 p-4 text-sm"><p className="font-bold">{student.label}</p><p className="mt-1 text-slate-500">{kind === 'tugas' ? 'Tugas' : 'Ujian'} · {activity.label}</p></div> : <>
                <RecordChoice label="Siswa" path={`${base}/anggota`} members selected={student} onChange={setStudent} error={form.errors.siswa_id} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Jenis penilaian"><select className="input" value={kind} onChange={(event) => { setKind(event.target.value); setActivity(null); }}><option value="tugas">Tugas</option><option value="ujian">Ujian</option></select></Field>
                    <RecordChoice key={kind} label={kind === 'tugas' ? 'Tugas' : 'Ujian'} path={`${base}/${kind}`} selected={activity} onChange={setActivity} error={form.errors[`${kind}_id`]} />
                </div>
            </>}
            {(grade || target) && <Notice message={form.errors.siswa_id || form.errors.tugas_id || form.errors.ujian_id} />}
            <Field label="Nilai (0–100)" error={form.errors.nilai}><input className="input max-w-xs" type="number" min="0" max="100" step="0.01" required value={form.data.nilai} onChange={(event) => form.setData('nilai', event.target.value)} /></Field>
            <Field label="Catatan untuk siswa (opsional)" error={form.errors.catatan}><textarea className="input" rows="3" maxLength={10000} value={form.data.catatan} onChange={(event) => form.setData('catatan', event.target.value)} /></Field>
            <div className="flex flex-wrap gap-3"><Button type="submit" disabled={form.processing || !student || !activity}>{form.processing ? 'Menyimpan...' : 'Simpan nilai'}</Button><Button variant="secondary" onClick={onCancel}>Batal</Button></div>
        </fieldset>
    </form>;
}

export function PendingSubmissionCard({ base, submission, editing, editorOpen, onEdit, onCancel, onSaved }) {
    const student = { id: submission.siswa_id, label: submission.siswa.nama_lengkap };
    const activity = { id: submission.tugas_id, label: submission.tugas.judul };
    const late = submission.status === 'terlambat';

    return <article className="surface flex flex-col gap-4 p-5">
        <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
                <h4 className="break-words font-bold text-slate-900">{activity.label}</h4>
                <p className="mt-1 break-words text-sm text-slate-600">{student.label}{submission.siswa.nis && ` · NIS ${submission.siswa.nis}`}</p>
            </div>
            <span className={`rounded-full px-3 py-1 text-xs font-semibold ${late ? 'bg-amber-50 text-amber-800' : 'bg-teal-50 text-teal-700'}`}>{late ? 'Dikumpulkan terlambat' : 'Dikumpulkan'}</span>
        </div>
        <p className="text-xs text-slate-500">Dikirim {formatDate(submission.submitted_at, true)}</p>
        {submission.catatan_siswa && <p className="whitespace-pre-wrap break-words text-sm leading-6 text-slate-600">{submission.catatan_siswa}</p>}
        {(!editing || submission.has_file) && <div className="flex flex-wrap items-center gap-4">
            {!editing && <Button onClick={onEdit} disabled={editorOpen}>Beri nilai</Button>}
            <SubmittedFileLink submission={submission} />
        </div>}
        {editing && <GradeEditor base={base} target={{ kind: 'tugas', student, activity }} onCancel={onCancel} onSaved={onSaved} />}
    </article>;
}

export default function GradesPanel({ kelasMapel, permissions }) {
    const base = `/api/v1/kelas-mapel/${kelasMapel.id}`;
    const canManage = permissions.manageAcademic && kelasMapel.status === 'aktif';
    const [page, setPage] = useState(1);
    const [pendingPage, setPendingPage] = useState(1);
    const result = useApiData(`${base}/penilaian?page=${page}`);
    const pending = useApiData(canManage ? `${base}/pengumpulan/belum-dinilai?page=${pendingPage}` : null);
    const [editor, setEditor] = useState(null);
    const [saved, setSaved] = useState('');
    const grades = result.data?.data?.data ?? [];
    const submissions = pending.data?.data;

    function openEditor(value) {
        setEditor(value);
        setSaved('');
    }

    function gradeSaved() {
        setEditor(null);
        setSaved('Nilai berhasil disimpan.');
        setPage(1);
        setPendingPage(1);
        result.reload();
        pending.reload();
    }

    return <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="text-lg font-bold text-slate-900">{permissions.isTeacher ? 'Penilaian siswa' : 'Nilai saya'}</h2><p className="mt-1 text-sm text-slate-500">{permissions.isTeacher ? 'Periksa pengumpulan tugas dan kelola nilai siswa.' : 'Lihat nilai dan masukan dari guru untuk aktivitas belajarmu.'}</p></div>{canManage && !editor && <Button onClick={() => openEditor({ grade: null })}>Tambah nilai</Button>}</div>
        <Notice tone="success" message={saved} />
        {canManage && editor && !editor.submissionId && <GradeEditor key={editor.grade?.id ?? 'new'} base={base} grade={editor.grade} onCancel={() => setEditor(null)} onSaved={gradeSaved} />}
        {canManage && <section className="space-y-4" aria-labelledby="pending-submissions-heading">
            <h3 id="pending-submissions-heading" className="font-bold text-slate-900">Pengumpulan belum dinilai{submissions && ` (${submissions.total})`}</h3>
            {pending.loading ? <LoadingState /> : pending.error ? <div className="surface space-y-3 p-5"><Notice message={pending.error} /><Button variant="secondary" onClick={pending.reload}>Coba lagi</Button></div> : <>
                {submissions?.data.length ? submissions.data.map((submission) => <PendingSubmissionCard
                    key={submission.id} base={base} submission={submission} editing={editor?.submissionId === submission.id} editorOpen={Boolean(editor)}
                    onEdit={() => openEditor({ submissionId: submission.id })} onCancel={() => setEditor(null)} onSaved={gradeSaved}
                />) : <p className="surface p-5 text-sm text-slate-500">Belum ada pengumpulan yang menunggu penilaian.</p>}
                <Pager meta={submissions} onPage={(nextPage) => {
                    if (editor?.submissionId) setEditor(null);
                    setPendingPage(nextPage);
                }} />
            </>}
        </section>}
        {permissions.isTeacher && <h3 className="font-bold text-slate-900">Riwayat nilai</h3>}
        {result.loading ? <LoadingState /> : result.error ? <div className="surface space-y-3 p-5"><Notice message={result.error} /><Button variant="secondary" onClick={result.reload}>Coba lagi</Button></div> : grades.length === 0 ? <EmptyState title="Belum ada nilai" description={permissions.isTeacher ? 'Nilai akan tampil setelah guru menilai tugas atau ujian siswa.' : 'Nilaimu akan muncul di sini setelah guru memberikan penilaian.'} /> : <div className="surface overflow-hidden">
            <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead className="bg-slate-50 text-xs text-slate-500"><tr>{permissions.isTeacher && <th className="px-5 py-4">Siswa</th>}<th className="px-5 py-4">Aktivitas</th><th className="px-5 py-4">Nilai</th><th className="px-5 py-4">Catatan</th><th className="px-5 py-4">Dinilai</th>{canManage && <th className="px-5 py-4"><span className="sr-only">Tindakan</span></th>}</tr></thead><tbody className="divide-y divide-slate-100">{grades.map((grade) => <tr key={grade.id}>
                {permissions.isTeacher && <td className="px-5 py-4 font-semibold">{grade.siswa?.nama_lengkap ?? 'Siswa'}</td>}
                <td className="px-5 py-4"><p className="font-semibold">{grade.tugas?.judul ?? grade.ujian?.judul ?? 'Aktivitas'}</p><p className="mt-1 text-xs text-slate-500">{grade.tugas?.deleted_at ? 'Tugas diarsipkan' : grade.tugas_id ? 'Tugas' : 'Ujian'}</p></td>
                <td className="px-5 py-4 text-lg font-bold text-teal-700">{grade.nilai === null ? '—' : Number(grade.nilai).toLocaleString('id-ID', { maximumFractionDigits: 2 })}</td>
                <td className="min-w-48 max-w-sm whitespace-pre-wrap break-words px-5 py-4 text-slate-500">{grade.catatan || '—'}</td><td className="whitespace-nowrap px-5 py-4 text-xs text-slate-500">{formatDate(grade.dinilai_at, true)}</td>
                {canManage && <td className="px-5 py-4">{!grade.tugas?.deleted_at && grade.siswa?.diterima_di_kelas && <Button variant="secondary" disabled={Boolean(editor)} onClick={() => openEditor({ grade })}>Edit</Button>}</td>}
            </tr>)}</tbody></table></div>
        </div>}
        <Pager meta={result.data?.data} onPage={setPage} />
    </div>;
}
