import { useState } from 'react';
import Icon from '@/Components/Icon';
import Modal from '@/Components/Modal';
import { DialogTitle } from '@headlessui/react';
import { Link } from '@inertiajs/react';
import { GradeEditor, GradeSummary, SubmittedFileLink } from './GradesPanel';
import { Button, EmptyState, Field, LoadingState, Notice, Pager, formatDate, toDateTimeInput, useApiData, useApiForm } from '@/Components/AcademicUI';

const taskNames = { tugas: 'Tugas', pr: 'Pekerjaan rumah', proyek: 'Proyek' };
const submissionNames = { belum: 'Belum dikumpulkan', dikumpulkan: 'Dikumpulkan', terlambat: 'Dikumpulkan terlambat' };

export function SubmissionAssessment({ submission, canManage, editing, onEdit }) {
    return <div className="flex flex-col gap-3">
        <GradeSummary grade={submission.penilaian} />
        <div className="flex flex-wrap items-center gap-4">
            {canManage && <Button disabled={editing} onClick={onEdit}>{submission.penilaian ? 'Edit nilai' : 'Beri nilai'}</Button>}
            <SubmittedFileLink submission={submission} />
        </div>
        {!canManage && <p className="text-xs text-slate-500">Penilaian dapat diubah oleh Guru Pengajar pada kelas aktif.</p>}
    </div>;
}

function TaskForm({ item, path, onSaved, onCancel }) {
    const form = useApiForm({ judul: item?.judul || '', jenis: item?.jenis || 'tugas', deskripsi: item?.deskripsi || '', deadline: toDateTimeInput(item?.deadline) });

    async function save(event) {
        event.preventDefault();
        const payload = { ...form.data, deadline: new Date(form.data.deadline).toISOString() };
        const result = await form.submit(item ? 'patch' : 'post', item ? `${path}/${item.id}` : path, payload);
        if (result) onSaved();
    }

    return (
        <form onSubmit={save} className="surface flex flex-col gap-5 p-5 sm:p-6">
            <h3 className="font-bold text-slate-900">{item ? 'Edit tugas' : 'Buat tugas'}</h3>
            <Notice message={form.errors._general} />
            <fieldset disabled={form.processing} className="flex flex-col gap-4">
                <Field label="Judul tugas" error={form.errors.judul}><input className="input" required maxLength={255} value={form.data.judul} onChange={(event) => form.setData('judul', event.target.value)} placeholder="Contoh: Latihan persamaan linear" /></Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Jenis tugas" error={form.errors.jenis}><select className="input" value={form.data.jenis} onChange={(event) => form.setData('jenis', event.target.value)}>{Object.entries(taskNames).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></Field>
                    <Field label="Batas pengumpulan (waktu lokal)" error={form.errors.deadline}><input className="input" type="datetime-local" required value={form.data.deadline} onChange={(event) => form.setData('deadline', event.target.value)} /></Field>
                </div>
                <Field label="Deskripsi dan petunjuk (opsional)" error={form.errors.deskripsi}><textarea className="input min-h-[130px]" rows={4} maxLength={20000} value={form.data.deskripsi} onChange={(event) => form.setData('deskripsi', event.target.value)} placeholder="Jelaskan pekerjaan yang harus diselesaikan siswa." /></Field>
            </fieldset>
            <div className="flex flex-wrap gap-3"><Button type="submit" disabled={form.processing}>{form.processing ? 'Menyimpan...' : 'Simpan tugas'}</Button><Button type="button" variant="secondary" disabled={form.processing} onClick={onCancel}>Batal</Button></div>
        </form>
    );
}

function SubmissionForm({ task, path, submission, onSaved }) {
    const form = useApiForm({ catatan_siswa: submission?.catatan_siswa || '', file: null });
    const [localError, setLocalError] = useState('');

    async function send(event) {
        event.preventDefault();
        setLocalError('');
        if (!form.data.file && !form.data.catatan_siswa.trim()) {
            setLocalError('Tambahkan berkas atau isi jawaban/catatan sebelum mengumpulkan.');
            return;
        }
        if (form.data.file?.size > 10 * 1024 * 1024) {
            setLocalError('Ukuran berkas maksimal 10 MB.');
            return;
        }
        const payload = new FormData();
        if (form.data.file) payload.append('file', form.data.file);
        payload.append('catatan_siswa', form.data.catatan_siswa);
        const result = await form.submit('post', `${path}/${task.id}/pengumpulan`, payload);
        if (result) onSaved();
    }

    return (
        <form onSubmit={send} className="flex flex-col gap-4 rounded-xl border border-teal-100 bg-teal-50/40 p-4 sm:p-5">
            <div><h4 className="text-sm font-bold text-slate-900">{submission ? 'Perbarui pengumpulan' : 'Kumpulkan tugas'}</h4><p className="mt-1 text-xs leading-5 text-slate-500">Kirim berkas, jawaban tertulis, atau keduanya. Pengumpulan setelah tenggat akan ditandai terlambat.</p></div>
            <Notice message={localError || form.errors._general} />
            <fieldset disabled={form.processing} className="flex flex-col gap-4">
                <Field label="Berkas tugas" error={form.errors.file}><input className="input" type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.zip" onChange={(event) => { setLocalError(''); form.setData('file', event.target.files?.[0] || null); }} /></Field>
                <p className="text-xs leading-5 text-slate-500">PDF, Word, JPG, PNG, atau ZIP. Maksimal 10 MB.{submission?.has_file ? ' Berkas sebelumnya tetap tersimpan jika tidak diganti.' : ''}</p>
                <Field label="Jawaban atau catatan" error={form.errors.catatan_siswa}><textarea className="input" rows={4} maxLength={10000} value={form.data.catatan_siswa} onChange={(event) => { setLocalError(''); form.setData('catatan_siswa', event.target.value); }} placeholder="Tulis jawaban atau catatan untuk guru." /></Field>
            </fieldset>
            <Button type="submit" className="self-start" disabled={form.processing}>{form.processing ? 'Mengirim...' : submission ? 'Kirim ulang tugas' : 'Kumpulkan tugas'}</Button>
        </form>
    );
}

function SubmissionList({ path, task, canManage, canReadGrades, kelasId }) {
    const [page, setPage] = useState(1);
    const [editingId, setEditingId] = useState(null);
    const [success, setSuccess] = useState('');
    const { data, loading, error, reload } = useApiData(`${path}/${task.id}/pengumpulan?page=${page}`);
    const records = data?.data;
    const items = records?.data || [];

    return (
        <div className="flex flex-col gap-4 border-t border-slate-100 pt-5">
            <h4 className="text-sm font-bold text-slate-900">{canReadGrades ? 'Penilaian pengumpulan siswa' : 'Status pengumpulan siswa'}{records ? ` (${records.total})` : ''}</h4>
            <Notice message={success} tone="success" />
            {loading ? <LoadingState /> : error ? <div className="flex flex-col items-start gap-3"><Notice message={error} /><Button type="button" variant="secondary" onClick={reload}>Coba lagi</Button></div> : !items.length ? <p className="rounded-xl bg-slate-50 p-5 text-sm text-slate-500">Belum ada siswa yang mengumpulkan tugas ini.</p> : (
                <>
                    <div className="flex flex-col gap-3">
                        {items.map((item) => (
                            <div key={item.id} className="flex flex-col gap-3 rounded-xl border border-slate-200 p-4">
                                <div className="flex flex-wrap items-start justify-between gap-3"><div><p className="text-sm font-bold text-slate-900">{item.siswa?.nama_lengkap || 'Siswa'}</p><p className="mt-1 text-xs text-slate-500">NIS/NISN: {item.siswa?.nis || '-'}</p></div><span className={`rounded-full px-3 py-1 text-xs font-semibold ${item.status === 'terlambat' ? 'bg-amber-50 text-amber-800' : 'bg-teal-50 text-teal-700'}`}>{submissionNames[item.status] || item.status}</span></div>
                                <p className="text-xs text-slate-500">Dikirim: {formatDate(item.submitted_at, true)}</p>
                                {canReadGrades && item.catatan_siswa && <p className="whitespace-pre-wrap break-words text-sm leading-6 text-slate-600">{item.catatan_siswa}</p>}
                                {canReadGrades && (canManage && editingId === item.id ? <GradeEditor
                                    base={`/api/v1/kelas-mapel/${kelasId}`} grade={item.penilaian}
                                    target={{ student: { id: item.siswa_id, label: item.siswa?.nama_lengkap || 'Siswa' }, activity: { id: task.id, label: task.judul } }}
                                    onCancel={() => setEditingId(null)} onSaved={() => { setEditingId(null); setSuccess('Nilai berhasil disimpan. Rekap kelas menggunakan nilai terbaru.'); reload(); }}
                                /> : <SubmissionAssessment submission={item} canManage={canManage} editing={editingId !== null} onEdit={() => { setSuccess(''); setEditingId(item.id); }} />)}
                            </div>
                        ))}
                    </div>
                    <Pager meta={records} onPage={(nextPage) => { setEditingId(null); setSuccess(''); setPage(nextPage); }} />
                </>
            )}
        </div>
    );
}

export function TaskCard({ task, path, permissions, canManage, canSubmit, editorOpen, onEdit, onDelete, onSubmitted }) {
    const [expanded, setExpanded] = useState(false);
    const submission = task.pengumpulan?.[0];
    const grade = task.penilaian?.[0];
    const late = new Date(task.deadline).getTime() < Date.now();
    const studentStatus = grade ? 'Sudah dinilai' : submission ? (submissionNames[submission.status] || submission.status) : late ? 'Lewat tenggat' : 'Belum dikumpulkan';
    const ownsTask = permissions.classRole === 'guru_piket' && permissions.teacherId != null && permissions.teacherId === task.guru_id;
    const canEdit = canManage || (permissions.createTask && ownsTask);
    const canReadGrades = permissions.isTeacher && permissions.viewGrades;
    const canViewSubmissions = permissions.viewAllSubmissions || permissions.classRole === 'guru_pengajar' || ownsTask;
    const viewDetails = !permissions.isTeacher || canViewSubmissions;

    return (
        <article className="surface flex flex-col gap-4 p-5 sm:p-6">
            <div className="flex items-start gap-4">
                <span className={`rounded-xl p-3 ${grade ? 'bg-teal-50 text-teal-700' : 'bg-amber-50 text-amber-700'}`}><Icon name={grade ? 'check' : 'clipboard'} /></span>
                <div className="flex min-w-0 flex-1 flex-col gap-2">
                    <div className="flex flex-wrap items-center justify-between gap-2"><span className="text-xs font-bold uppercase tracking-wide text-slate-500">{taskNames[task.jenis] || task.jenis}</span>{!permissions.isTeacher && <span className={`rounded-full px-3 py-1 text-xs font-semibold ${grade || submission?.status === 'dikumpulkan' ? 'bg-teal-50 text-teal-700' : 'bg-amber-50 text-amber-800'}`}>{studentStatus}</span>}</div>
                    <h3 className="break-words text-base font-bold text-slate-900">{task.judul}</h3>
                    <p className="text-sm text-slate-500">Tenggat: {formatDate(task.deadline, true)}</p>
                </div>
            </div>
            {task.deskripsi && <p className="whitespace-pre-wrap break-words text-sm leading-6 text-slate-600">{task.deskripsi}</p>}
            {(grade || submission) && !permissions.isTeacher && <GradeSummary grade={grade} />}
            <div className="flex flex-wrap items-center gap-4">
                {viewDetails && <button type="button" className="text-sm font-bold text-teal-700 hover:underline" aria-expanded={expanded} aria-controls={`submission-${task.id}`} onClick={() => setExpanded((value) => !value)}>{expanded ? 'Tutup detail' : permissions.isTeacher ? (canReadGrades ? 'Penilaian' : 'Status pengumpulan') : submission || grade ? 'Lihat detail pengumpulan' : canSubmit ? 'Kumpulkan tugas' : 'Lihat detail pengumpulan'}</button>}
                {canEdit && !editorOpen && <>
                    <button type="button" className="text-sm font-semibold text-slate-500 hover:text-teal-700" onClick={() => onEdit(task)}>Edit tugas</button>
                    <button type="button" className="text-sm font-semibold text-red-700 hover:underline" onClick={() => onDelete(task)}>Hapus tugas</button>
                </>}
            </div>
            {expanded && viewDetails && <div id={`submission-${task.id}`} className="flex flex-col gap-4">
                {permissions.isTeacher ? <SubmissionList path={path} task={task} canManage={canManage} canReadGrades={canReadGrades} kelasId={task.kelas_mapel_id} /> : (
                    <>
                        {submission && <div className="flex flex-col gap-3 rounded-xl bg-slate-50 p-4"><p className="text-sm font-bold text-slate-900">Pengumpulan terakhir</p><p className="text-xs text-slate-500">Dikirim: {formatDate(submission.submitted_at, true)}</p>{submission.catatan_siswa && <p className="whitespace-pre-wrap break-words text-sm leading-6 text-slate-600">{submission.catatan_siswa}</p>}</div>}
                        {grade ? <p className="text-sm text-slate-500">Tugas yang sudah dinilai tidak dapat dikumpulkan ulang.</p> : canSubmit ? <SubmissionForm key={`${task.id}-${submission?.updated_at || 'new'}`} task={task} path={path} submission={submission} onSaved={onSubmitted} /> : <p className="text-sm text-slate-500">Pengumpulan tidak tersedia untuk kelas ini.</p>}
                    </>
                )}
            </div>}
        </article>
    );
}

export default function TasksPanel({ kelasMapel, permissions }) {
    const [page, setPage] = useState(1);
    const path = `/api/v1/kelas-mapel/${kelasMapel.id}/tugas`;
    const { data, loading, error, reload } = useApiData(`${path}?page=${page}`);
    const [editor, setEditor] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const removal = useApiForm({});
    const [success, setSuccess] = useState('');
    const records = data?.data;
    const items = records?.data || [];
    const canManage = permissions.manageAcademic && kelasMapel.status === 'aktif';
    const canCreate = permissions.createTask && kelasMapel.status === 'aktif';
    const canSubmit = permissions.submit && kelasMapel.status === 'aktif';

    function saved(message) {
        setEditor(null);
        setSuccess(message);
        reload();
    }

    async function removeTask() {
        if (!await removal.submit('delete', `${path}/${deleting.id}`)) return;
        setDeleting(null);
        setPage(1);
        saved('Tugas berhasil dihapus dari daftar.');
    }

    return (
        <section className="flex flex-col gap-5" aria-label="Tugas">
            <div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="text-lg font-bold text-slate-900">Tugas</h2><p className="mt-1 text-sm text-slate-500">{permissions.isTeacher ? 'Kelola tugas dan pantau hasil pekerjaan siswa.' : 'Lihat petunjuk, kumpulkan pekerjaan, dan periksa nilaimu.'}</p></div>{canCreate && !editor && <Button type="button" onClick={() => { setSuccess(''); setEditor({}); }}>Buat tugas</Button>}</div>
            <Notice message={success} tone="success" />
            {permissions.viewRekap && <div className="surface flex flex-wrap items-center justify-between gap-3 p-4"><p className="text-sm text-slate-600">Nilai tugas dapat digabung dengan nilai ujian sebagai bahan nilai rapor.</p><Link className="text-sm font-bold text-teal-700 hover:underline" href={route('subjects.section', { subject: kelasMapel.id, section: 'rekap' })}>Rekap akhir semester</Link></div>}
            {canCreate && editor && <TaskForm key={editor.id || 'new'} item={editor.id ? editor : null} path={path} onSaved={() => saved('Tugas berhasil disimpan.')} onCancel={() => setEditor(null)} />}
            {loading ? <LoadingState /> : error ? <div className="surface flex flex-col items-start gap-3 p-5"><Notice message={error} /><Button type="button" variant="secondary" onClick={reload}>Coba lagi</Button></div> : !items.length ? <EmptyState title="Belum ada tugas" description="Tugas, PR, dan proyek akan muncul setelah ditambahkan guru." /> : (
                <div className="flex flex-col gap-4">
                    {items.map((task) => <TaskCard key={task.id} task={task} path={path} permissions={permissions} canManage={canManage} canSubmit={canSubmit} editorOpen={Boolean(editor)} onEdit={(item) => { setSuccess(''); setEditor(item); }} onDelete={(item) => { removal.setData({}); setDeleting(item); }} onSubmitted={() => saved('Tugas berhasil dikumpulkan.')} />)}
                    <Pager meta={records} onPage={setPage} />
                </div>
            )}
            <Modal show={Boolean(deleting)} onClose={() => setDeleting(null)} closeable={!removal.processing} maxWidth="md">
                <div className="flex flex-col gap-4 p-6">
                    <DialogTitle className="text-lg font-bold">Hapus tugas?</DialogTitle>
                    <p className="text-sm leading-6 text-slate-600">Tugas “{deleting?.judul}” akan hilang dari daftar. Riwayat pengumpulan dan nilai tetap tersimpan.</p>
                    <Notice message={removal.errors._general} />
                    <div className="flex flex-wrap justify-end gap-3">
                        <Button variant="secondary" disabled={removal.processing} onClick={() => setDeleting(null)}>Batal</Button>
                        <Button variant="danger" disabled={removal.processing} onClick={removeTask}>{removal.processing ? 'Menghapus...' : 'Hapus tugas'}</Button>
                    </div>
                </div>
            </Modal>
        </section>
    );
}
