import { Button, EmptyState, Field, LoadingState, Notice, Pager, useApiData, useApiForm } from '@/Components/AcademicUI';
import { useState } from 'react';
import { RecordChoice } from './GradesPanel';

const types = { tugas: 'Tugas', UH: 'Ulangan harian', US: 'Ujian semester' };
const sources = { manual: 'Manual', excel: 'Excel', sintas: 'SINTAS' };
const formatScore = (nilai) => nilai == null ? '—' : Number(nilai).toLocaleString('id-ID', { maximumFractionDigits: 2 });

export function GradeDetails({ entries }) {
    return <div className="overflow-x-auto">
        <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs text-slate-600"><tr>
                {['Penilaian', 'Jenis', 'Sumber', 'Nilai', 'Bobot', 'Catatan'].map((label) => <th key={label} scope="col" className="px-3 py-2">{label}</th>)}
            </tr></thead>
            <tbody className="divide-y divide-slate-100">{entries.map((entry, index) => <tr key={index}>
                <td className="min-w-40 break-words px-3 py-2 font-semibold">{entry.judul}</td>
                <td className="px-3 py-2">{types[entry.jenis]}</td>
                <td className="px-3 py-2">{sources[entry.sumber]}</td>
                <td className="px-3 py-2 font-semibold text-teal-700">{formatScore(entry.nilai)}</td>
                <td className="px-3 py-2">{formatScore(entry.bobot)}</td>
                <td className="min-w-36 max-w-sm whitespace-pre-wrap break-words px-3 py-2 text-slate-600">{entry.catatan || '—'}</td>
            </tr>)}</tbody>
        </table>
    </div>;
}

function ExtraGradeEditor({ base, record, onSaved, onCancel }) {
    const [student, setStudent] = useState(record ? { id: record.siswa_id, label: record.siswa?.nama_lengkap ?? 'Siswa' } : null);
    const form = useApiForm({
        judul: record?.judul ?? '', jenis: record?.jenis ?? 'tugas', nilai: record?.nilai ?? '',
        bobot: record?.bobot ?? '', catatan: record?.catatan ?? '',
    });

    async function save(event) {
        event.preventDefault();
        if (!student) return;
        const path = `${base}/nilai-tambahan`;
        const response = await form.submit(record ? 'patch' : 'post', record ? `${path}/${record.id}` : path, {
            ...form.data, siswa_id: student.id, bobot: form.data.bobot === '' ? null : form.data.bobot,
        });
        if (response) onSaved('Nilai tambahan berhasil disimpan.');
    }

    return <form onSubmit={save} className="rounded-xl border border-slate-200 p-4">
        <fieldset disabled={form.processing} className="space-y-4">
            <h3 className="font-bold">{record ? 'Edit nilai tambahan' : 'Tambah nilai manual'}</h3>
            <Notice message={form.errors._general} />
            <RecordChoice label="Siswa" path={`${base}/anggota`} members selected={student} onChange={setStudent} error={form.errors.siswa_id} />
            <Field label="Judul penilaian" error={form.errors.judul}><input className="input" value={form.data.judul} onChange={(event) => form.setData('judul', event.target.value)} required maxLength={255} /></Field>
            <div className="grid gap-4 sm:grid-cols-3">
                <Field label="Jenis penilaian" error={form.errors.jenis}><select className="input" value={form.data.jenis} onChange={(event) => form.setData('jenis', event.target.value)}>{Object.entries(types).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></Field>
                <Field label="Nilai (0–100)" error={form.errors.nilai}><input className="input" type="number" min="0" max="100" step="0.01" required value={form.data.nilai} onChange={(event) => form.setData('nilai', event.target.value)} /></Field>
                <Field label="Bobot relatif (opsional)" error={form.errors.bobot}><input className="input" type="number" min="0.01" max="100" step="0.01" placeholder="1" value={form.data.bobot} onChange={(event) => form.setData('bobot', event.target.value)} /></Field>
            </div>
            <p className="text-xs text-slate-500">Bobot relatif dipakai untuk rata-rata dalam jenis penilaian yang sama. Biarkan kosong untuk bobot 1.</p>
            <Field label="Keterangan (opsional)" error={form.errors.catatan}><textarea className="input" rows={3} maxLength={1000} value={form.data.catatan} onChange={(event) => form.setData('catatan', event.target.value)} /></Field>
            <div className="flex flex-wrap gap-3"><Button type="submit" disabled={!student || form.processing}>Simpan nilai</Button><Button variant="secondary" onClick={onCancel}>Batal</Button></div>
        </fieldset>
    </form>;
}

function ExcelImport({ base, onSaved, onCancel }) {
    const form = useApiForm({ file: null, mode: 'skip' });
    const [preview, setPreview] = useState(null);

    async function review(event) {
        event.preventDefault();
        if (!form.data.file) return;
        const payload = new FormData();
        payload.append('file', form.data.file);
        setPreview(null);
        const response = await form.submit('post', `${base}/rekap/excel/preview`, payload);
        if (response) setPreview(response.data);
    }

    async function confirmImport(event) {
        event.preventDefault();
        if (!preview?.token) return;
        const response = await form.submit('post', `${base}/rekap/excel/confirm`, { token: preview.token, mode: form.data.mode });
        if (response) {
            const { inserted, updated, skipped } = response.data;
            onSaved(`${inserted} nilai ditambahkan, ${updated} diperbarui, dan ${skipped} dilewati.`);
        }
    }

    return <div className="space-y-4 rounded-xl border border-slate-200 p-4">
        <div className="flex flex-wrap items-center justify-between gap-3"><h3 className="font-bold">Import Excel</h3><a className="button-secondary" href={`${base}/rekap/excel/template`}>Unduh template</a></div>
        <p className="text-sm text-slate-600">Isi template .xlsx dengan NIS atau ID siswa pada kelas ini. Gunakan jenis tugas, UH, atau US. Maksimal 500 baris dan 5 MB per berkas.</p>
        <Notice message={form.errors._general} />
        <form onSubmit={review} className="space-y-3">
            <Field label="Berkas Excel (.xlsx)" error={form.errors.file}>
                <input className="input" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required disabled={form.processing} onChange={(event) => { form.setData({ file: event.target.files[0] ?? null, mode: 'skip' }); setPreview(null); }} />
            </Field>
            <div className="flex flex-wrap gap-3"><Button type="submit" disabled={!form.data.file || form.processing}>{form.processing ? 'Memproses...' : 'Lihat preview'}</Button><Button variant="secondary" disabled={form.processing} onClick={onCancel}>Batal</Button></div>
        </form>
        {preview && <form onSubmit={confirmImport} className="space-y-4 border-t border-slate-200 pt-4">
            <h4 className="font-bold">Preview nilai</h4>
            {preview.errors.length > 0 && <div role="alert" className="rounded-xl bg-red-50 p-4 text-sm text-red-800"><p>Perbaiki berkas lalu unggah kembali.</p><ul className="mt-2 list-disc pl-5">{preview.errors.map(({ row, message }, index) => <li key={index}>{row ? `Baris ${row}. ` : ''}{message}</li>)}</ul></div>}
            {preview.rows.length > 0 && <div className="max-h-80 overflow-auto rounded-lg border border-slate-200">
                <table className="w-full text-left text-sm">
                    <thead className="sticky top-0 bg-slate-50 text-xs text-slate-600"><tr>{['Baris', 'Siswa', 'Penilaian', 'Nilai baru', 'Bobot', 'Keterangan', 'Nilai tersimpan'].map((label) => <th key={label} scope="col" className="px-3 py-2">{label}</th>)}</tr></thead>
                    <tbody className="divide-y divide-slate-100">{preview.rows.map((row) => <tr key={row.row}>
                        <td className="px-3 py-2">{row.row}</td><td className="px-3 py-2">{row.nama_lengkap}<span className="block text-xs text-slate-500">{row.nis}</span></td>
                        <td className="px-3 py-2">{row.judul}<span className="block text-xs text-slate-500">{types[row.jenis]}</span></td>
                        <td className="px-3 py-2">{formatScore(row.nilai)}</td><td className="px-3 py-2">{formatScore(row.bobot)}</td>
                        <td className="min-w-36 break-words px-3 py-2">{row.catatan || '—'}</td><td className="px-3 py-2">{row.existing ? formatScore(row.existing.nilai) : 'Baru'}</td>
                    </tr>)}</tbody>
                </table>
            </div>}
            {preview.token && <>
                <Field label="Jika nilai sudah ada"><select className="input" disabled={form.processing} value={form.data.mode} onChange={(event) => form.setData('mode', event.target.value)}><option value="skip">Lewati nilai yang sudah ada</option><option value="update">Perbarui nilai yang sudah ada</option></select></Field>
                <Button type="submit" disabled={form.processing}>Konfirmasi dan simpan</Button>
            </>}
        </form>}
    </div>;
}

export default function SupplementalGradesPanel({ base, canManage, onChanged }) {
    const [page, setPage] = useState(1);
    const [editor, setEditor] = useState(null);
    const [saved, setSaved] = useState('');
    const list = useApiData(`${base}/nilai-tambahan?page=${page}`);
    const records = list.data?.data?.data ?? [];

    function refresh(message) {
        setEditor(null);
        setSaved(message);
        setPage(1);
        list.reload();
        onChanged();
    }

    return <section className="surface space-y-4 p-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h3 className="font-bold">Nilai manual dan Excel</h3>
            {canManage && !editor && <div className="flex flex-wrap gap-2"><Button onClick={() => { setSaved(''); setEditor({ type: 'manual' }); }}>Tambah nilai manual</Button><Button variant="secondary" onClick={() => { setSaved(''); setEditor({ type: 'excel' }); }}>Import Excel</Button></div>}
        </div>
        <Notice tone="success" message={saved} />
        {canManage && editor?.type === 'manual' && <ExtraGradeEditor key={editor.record?.id ?? 'new'} base={base} record={editor.record} onSaved={refresh} onCancel={() => setEditor(null)} />}
        {canManage && editor?.type === 'excel' && <ExcelImport base={base} onSaved={refresh} onCancel={() => setEditor(null)} />}
        {list.loading ? <LoadingState /> : list.error ? <><Notice message={list.error} /><Button variant="secondary" onClick={list.reload}>Coba lagi</Button></> : records.length === 0 ? <EmptyState title="Belum ada nilai tambahan" /> : <ul className="divide-y divide-slate-100">{records.map((record) => <li key={record.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
            <div className="min-w-0"><p className="break-words font-semibold">{record.judul} · {formatScore(record.nilai)}</p><p className="text-xs text-slate-600">{record.siswa?.nama_lengkap} · {types[record.jenis]} · {sources[record.sumber]}</p></div>
            {canManage && <Button variant="secondary" disabled={Boolean(editor)} onClick={() => { setSaved(''); setEditor({ type: 'manual', record }); }}>Edit</Button>}
        </li>)}</ul>}
        <Pager meta={list.data?.data} onPage={setPage} />
    </section>;
}
