import { Button, EmptyState, Field, LoadingState, Notice, Pager, StatusBadge, formatDate, useApiData, useApiForm } from '@/Components/AcademicUI';
import Modal from '@/Components/Modal';
import { DialogTitle } from '@headlessui/react';
import { useState } from 'react';

export function SchoolAdminAccess({ admin }) {
    if (!admin) return null;
    return <div className="surface flex flex-col gap-2 border-teal-100 bg-teal-50 p-5">
        <p className="text-sm font-bold text-teal-900">{admin.nama_lengkap}</p>
        <p className="text-xs font-semibold text-teal-800">Admin sekolah · Akses tetap</p>
        <p className="text-xs leading-5 text-teal-800">Admin sekolah dapat memantau kelas. Akses ini dikelola melalui keanggotaan sekolah.</p>
    </div>;
}

export function classroomTeacherAccess({ entries = [], teachers = [], creatorId, adminId }) {
    return {
        entries: entries.filter((entry) => entry.guru_id !== adminId || entry.guru_id === creatorId),
        options: teachers.filter((teacher) => teacher.id !== creatorId && teacher.id !== adminId),
    };
}

function StudentMembers({ base, canReview }) {
    const [page, setPage] = useState(1);
    const [decision, setDecision] = useState(null);
    const members = useApiData(`${base}/anggota?page=${page}`);
    const review = useApiForm({});
    const addition = useApiForm({ nis: '' });
    const [added, setAdded] = useState('');

    function beginDecision(member, status) {
        review.setData({});
        setDecision({ member, status });
    }

    async function confirm() {
        const path = `${base}/anggota/${decision.member.id}`;
        const result = decision.status === 'remove'
            ? await review.submit('delete', path)
            : await review.submit('patch', path, { status: decision.status });
        if (result) {
            setDecision(null);
            members.reload();
        }
    }

    async function addStudent(event) {
        event.preventDefault();
        const result = await addition.submit('post', `${base}/anggota`, { nis: addition.data.nis.trim() });
        if (result) {
            addition.setData('nis', '');
            setAdded('Siswa berhasil ditambahkan.');
            setPage(1);
            members.reload();
        }
    }

    const studentRows = members.data?.data?.data ?? [];
    const remove = decision?.status === 'remove';
    const approve = decision?.status === 'diterima';
    return <section className="flex flex-col gap-5">
        <div className="flex items-start justify-between gap-3">
            <div><h2 className="text-xl font-bold">Anggota kelas</h2><p className="mt-2 text-sm text-slate-500">{canReview ? 'Tambahkan siswa dengan NIS atau tinjau permintaan bergabung.' : 'Daftar siswa dan status keanggotaan kelas.'}</p></div>
            <Button variant="secondary" onClick={members.reload}>Perbarui</Button>
        </div>
        {canReview && <form onSubmit={addStudent} className="surface flex flex-col gap-4 p-5">
            <div className="flex flex-wrap items-end gap-3">
                <div className="min-w-48 flex-1"><Field label="NIS siswa" error={addition.errors.nis}><input className="input" required maxLength={20} inputMode="numeric" value={addition.data.nis} disabled={addition.processing} onChange={(event) => { setAdded(''); addition.setData('nis', event.target.value); }} /></Field></div>
                <Button type="submit" disabled={addition.processing}>{addition.processing ? 'Menambahkan...' : 'Tambah siswa'}</Button>
            </div>
            <Notice message={addition.errors._general} />
            <Notice tone="success" message={added} />
        </form>}
        <Notice tone="success" message={review.message} />
        {members.loading ? <LoadingState /> : members.error ? <Notice message={members.error} /> : <>
            {studentRows.length ? <div className="surface overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="bg-slate-50 text-xs text-slate-500"><tr><th className="p-4">Siswa / NIS</th><th className="p-4">Pengajuan</th><th className="p-4">Status</th>{canReview && <th className="p-4">Tindakan</th>}</tr></thead>
                    <tbody>{studentRows.map((member) => <tr key={member.id} className="border-t border-slate-100">
                        <td className="p-4"><p className="font-semibold">{member.siswa?.nama_lengkap}</p><p className="mt-1 text-xs text-slate-500">{member.siswa?.nis || 'NIS belum diisi'}</p></td>
                        <td className="p-4 text-xs text-slate-500">
                            {formatDate(member.requested_at)}
                            <span className="mt-1 block">{member.join_method === 'manual' ? 'Ditambahkan guru' : member.join_method === 'link' ? 'Melalui link' : 'Melalui kode kelas'}</span>
                        </td>
                        <td className="p-4"><StatusBadge status={member.status} /></td>
                        {canReview && <td className="p-4">
                            {member.status === 'pending' && <div className="flex gap-2">
                                <Button onClick={() => beginDecision(member, 'diterima')}>Terima</Button>
                                <Button variant="danger" onClick={() => beginDecision(member, 'ditolak')}>Tolak</Button>
                            </div>}
                            {member.status === 'diterima' && <Button variant="danger" onClick={() => beginDecision(member, 'remove')}>Keluarkan</Button>}
                        </td>}
                    </tr>)}</tbody>
                </table>
            </div> : <EmptyState title="Belum ada anggota" description="Siswa dapat bergabung melalui kode atau link undangan kelas." />}
            <Pager meta={members.data?.data} onPage={setPage} />
        </>}
        <Modal show={Boolean(decision)} onClose={() => setDecision(null)} closeable={!review.processing} maxWidth="md">
            <div className="flex flex-col gap-4 p-6">
                <DialogTitle className="text-lg font-bold">{remove ? 'Keluarkan siswa?' : approve ? 'Terima siswa?' : 'Tolak permintaan?'}</DialogTitle>
                <p className="text-sm leading-6 text-slate-600">{decision?.member.siswa?.nama_lengkap} {approve ? 'akan mendapat akses ke kelas.' : 'tidak akan memiliki akses ke kelas.'}</p>
                <Notice message={review.errors._general || review.errors.status} />
                <div className="flex flex-wrap justify-end gap-3">
                    <Button variant="secondary" disabled={review.processing} onClick={() => setDecision(null)}>Batal</Button>
                    <Button variant={approve ? 'primary' : 'danger'} disabled={review.processing} onClick={confirm}>{review.processing ? 'Memproses...' : 'Ya, lanjutkan'}</Button>
                </div>
            </div>
        </Modal>
    </section>;
}

function TeacherMembers({ base, kelasMapel, canInvite }) {
    const resource = useApiData(`${base}/whitelist`);
    const master = useApiData(canInvite && kelasMapel.sekolah_id ? `/api/v1/master-data?kelas_mapel_id=${kelasMapel.id}` : null);
    const invitation = useApiForm({ email: '', guru_id: '' });
    const [feedback, setFeedback] = useState('');
    const admin = resource.data?.implicit_admin;
    const { entries, options } = classroomTeacherAccess({
        entries: resource.data?.data, teachers: master.data?.guru,
        creatorId: kelasMapel.guru_pembuat_id, adminId: admin?.id,
    });

    async function invite(event) {
        event.preventDefault();
        setFeedback('');
        const target = invitation.data.guru_id ? { guru_id: invitation.data.guru_id } : { email: invitation.data.email.trim() };
        const result = await invitation.submit('post', `${base}/whitelist`, { ...target, status: 'aktif' });
        if (result) {
            invitation.setData({ email: '', guru_id: '' });
            setFeedback('Guru Piket berhasil ditambahkan.');
            resource.reload();
        }
    }

    async function changeAccess(item) {
        setFeedback('');
        const active = item.status === 'aktif';
        const result = await invitation.submit('post', `${base}/whitelist`, { guru_id: item.guru_id, status: active ? 'nonaktif' : 'aktif' });
        if (result) {
            setFeedback(active ? 'Akses Guru Piket dicabut.' : 'Akses Guru Piket diaktifkan.');
            resource.reload();
        }
    }

    return <section className="flex flex-col gap-4">
        <div><h2 className="text-xl font-bold">Guru kelas</h2><p className="mt-2 text-sm text-slate-500">Guru Pengajar memiliki kelas. Guru Piket dapat membuat tugas dan pengumuman di kelas yang mengundangnya.</p></div>
        {resource.loading ? <LoadingState /> : resource.error ? <>
            <Notice message={resource.error} /><Button variant="secondary" onClick={resource.reload}>Coba lagi</Button>
        </> : <>
            {admin?.id !== kelasMapel.guru_pembuat_id && <SchoolAdminAccess admin={admin} />}
            <div className="surface divide-y divide-slate-100">{entries.map((item) => {
                const owner = item.guru_id === kelasMapel.guru_pembuat_id;
                return <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 p-5">
                    <div><p className="text-sm font-bold">{item.guru?.nama_lengkap}</p><p className="mt-1 text-xs text-slate-500">{owner ? 'Guru Pengajar · Pemilik' : 'Guru Piket'}</p></div>
                    <div className="flex flex-wrap items-center gap-3">
                        <StatusBadge status={item.status} />
                        {canInvite && !owner && <Button variant={item.status === 'aktif' ? 'danger' : 'secondary'} disabled={invitation.processing} onClick={() => changeAccess(item)}>{item.status === 'aktif' ? 'Cabut akses' : 'Aktifkan akses'}</Button>}
                    </div>
                </div>;
            })}</div>
        </>}
        {canInvite && <form onSubmit={invite} className="surface flex flex-col gap-4 p-5">
            <h3 className="font-bold">Undang Guru Piket</h3>
            <Field label="Email akun guru" error={invitation.errors.email}><input className="input" type="email" autoComplete="off" required={!invitation.data.guru_id} maxLength={255} value={invitation.data.email} disabled={invitation.processing || Boolean(invitation.data.guru_id)} onChange={(event) => invitation.setData('email', event.target.value)} /></Field>
            {options.length > 0 && <Field label="Atau pilih guru dari sekolah" error={invitation.errors.guru_id}><select className="input" value={invitation.data.guru_id} disabled={invitation.processing} onChange={(event) => invitation.setData('guru_id', event.target.value)}><option value="">Pilih guru</option>{options.map((item) => <option key={item.id} value={item.id}>{item.nama_lengkap}</option>)}</select></Field>}
            <Button className="self-start" type="submit" disabled={invitation.processing}>{invitation.processing ? 'Menyimpan...' : 'Undang guru'}</Button>
        </form>}
        <Notice message={invitation.errors._general || invitation.errors.status} />
        <Notice tone="success" message={feedback} />
    </section>;
}

export default function MembersPanel({ kelasMapel, permissions }) {
    const base = `/api/v1/kelas-mapel/${kelasMapel.id}`;
    const canInvite = permissions.reviewMembers && kelasMapel.status === 'aktif';

    return <div className="flex flex-col gap-7">
        <StudentMembers base={base} canReview={permissions.reviewMembers} />
        <TeacherMembers base={base} kelasMapel={kelasMapel} canInvite={canInvite} />
    </div>;
}
