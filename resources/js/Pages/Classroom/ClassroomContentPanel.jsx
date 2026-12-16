import { Button, EmptyState, Field, LoadingState, Notice, Pager, formatDate, useApiData, useApiForm } from '@/Components/AcademicUI';
import Modal from '@/Components/Modal';
import { DialogTitle } from '@headlessui/react';
import { useState } from 'react';

function ContentForm({ item, label, path, onSaved, onCancel }) {
    const form = useApiForm({ judul: item?.judul ?? '', isi: item?.isi ?? '', tautan: item?.tautan ?? '' });

    async function save(event) {
        event.preventDefault();
        const payload = { ...form.data, tautan: form.data.tautan.trim() || null };
        const result = await form.submit(item ? 'patch' : 'post', item ? `${path}/${item.id}` : path, payload);
        if (result) onSaved();
    }

    return <form onSubmit={save} className="surface flex flex-col gap-5 p-5 sm:p-6">
        <h3 className="font-bold text-slate-900">{item ? 'Edit' : 'Buat'} {label.toLowerCase()}</h3>
        <Notice message={form.errors._general} />
        <fieldset disabled={form.processing} className="flex flex-col gap-4">
            <Field label="Judul" error={form.errors.judul}><input className="input" required maxLength={255} value={form.data.judul} onChange={(event) => form.setData('judul', event.target.value)} /></Field>
            <Field label="Isi" error={form.errors.isi}><textarea className="input" required rows={5} maxLength={20000} value={form.data.isi} onChange={(event) => form.setData('isi', event.target.value)} /></Field>
            <Field label="Tautan HTTPS (opsional)" error={form.errors.tautan}><input className="input" type="url" placeholder="https://..." maxLength={2048} value={form.data.tautan} onChange={(event) => form.setData('tautan', event.target.value)} /></Field>
        </fieldset>
        <div className="flex flex-wrap gap-3">
            <Button type="submit" disabled={form.processing}>{form.processing ? 'Menyimpan...' : 'Simpan'}</Button>
            <Button variant="secondary" disabled={form.processing} onClick={onCancel}>Batal</Button>
        </div>
    </form>;
}

export function ContentCard({ item, canAct, onEdit, onDelete }) {
    const safeLink = typeof item.tautan === 'string' && /^https:\/\//i.test(item.tautan) ? item.tautan : null;

    return <article className="surface flex flex-col gap-3 p-5 sm:p-6">
        <h3 className="break-words font-bold text-slate-900">{item.judul}</h3>
        <p className="text-xs text-slate-500">{item.guru?.nama_lengkap} · {formatDate(item.created_at, true)}</p>
        <p className="whitespace-pre-wrap break-words text-sm leading-6 text-slate-700">{item.isi}</p>
        {safeLink && <a href={safeLink} target="_blank" rel="noopener noreferrer" className="self-start text-sm font-semibold text-teal-700 hover:underline">Buka tautan</a>}
        {canAct && <div className="flex flex-wrap gap-3">
            {item.can_update && <Button variant="secondary" onClick={() => onEdit(item)}>Edit</Button>}
            {item.can_delete && <Button variant="danger" onClick={() => onDelete(item)}>Hapus</Button>}
        </div>}
    </article>;
}

export default function ClassroomContentPanel({ kelasMapel, permissions, section }) {
    const label = section === 'materi' ? 'Materi' : 'Pengumuman';
    const canCreate = kelasMapel.status === 'aktif' && (section === 'materi' ? permissions.manageAcademic : permissions.createAnnouncement);
    const path = `/api/v1/kelas-mapel/${kelasMapel.id}/${section}`;
    const [page, setPage] = useState(1);
    const [editor, setEditor] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const [feedback, setFeedback] = useState('');
    const removal = useApiForm({});
    const resource = useApiData(`${path}?page=${page}`);
    const records = resource.data?.data;
    const items = records?.data ?? [];

    function saved(message) {
        setEditor(null);
        setDeleting(null);
        setFeedback(message);
        setPage(1);
        resource.reload();
    }

    async function removeItem() {
        if (await removal.submit('delete', `${path}/${deleting.id}`)) saved(`${label} berhasil dihapus.`);
    }

    return <section className="flex flex-col gap-5" aria-label={label}>
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="text-lg font-bold text-slate-900">{label}</h2>
            {canCreate && !editor && <Button onClick={() => { setFeedback(''); setEditor({}); }}>Buat {label.toLowerCase()}</Button>}
        </div>
        <Notice tone="success" message={feedback} />
        {editor && <ContentForm key={editor.id ?? 'new'} item={editor.id ? editor : null} label={label} path={path} onSaved={() => saved(`${label} berhasil disimpan.`)} onCancel={() => setEditor(null)} />}
        {resource.loading ? <LoadingState /> : resource.error ? <div className="flex flex-col items-start gap-3">
            <Notice message={resource.error} /><Button variant="secondary" onClick={resource.reload}>Coba lagi</Button>
        </div> : items.length ? <div className="flex flex-col gap-4">
            {items.map((item) => <ContentCard key={item.id} item={item} canAct={!editor} onEdit={setEditor} onDelete={(entry) => { removal.setData({}); setDeleting(entry); }} />)}
            <Pager meta={records} onPage={setPage} />
        </div> : <EmptyState title={`Belum ada ${label.toLowerCase()}`} />}
        <Modal show={Boolean(deleting)} onClose={() => setDeleting(null)} closeable={!removal.processing} maxWidth="md">
            <div className="flex flex-col gap-4 p-6">
                <DialogTitle className="text-lg font-bold">Hapus {label.toLowerCase()}?</DialogTitle>
                <p className="text-sm leading-6 text-slate-600">“{deleting?.judul}” akan hilang dari halaman kelas.</p>
                <Notice message={removal.errors._general} />
                <div className="flex flex-wrap justify-end gap-3">
                    <Button variant="secondary" disabled={removal.processing} onClick={() => setDeleting(null)}>Batal</Button>
                    <Button variant="danger" disabled={removal.processing} onClick={removeItem}>{removal.processing ? 'Menghapus...' : 'Hapus'}</Button>
                </div>
            </div>
        </Modal>
    </section>;
}
