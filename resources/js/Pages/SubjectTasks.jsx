import { Notice, StatusBadge } from '@/Components/AcademicUI';
import StudentLayout from '@/Layouts/StudentLayout';
import { Head, Link } from '@inertiajs/react';
import TasksPanel from './Classroom/TasksPanel';
import SchedulePanel from './Classroom/SchedulePanel';
import ExamsPanel from './Classroom/ExamsPanel';
import GradesPanel from './Classroom/GradesPanel';
import RecapPanel from './Classroom/RecapPanel';
import MembersPanel from './Classroom/MembersPanel';
import SettingsPanel from './Classroom/SettingsPanel';
import ClassroomContentPanel from './Classroom/ClassroomContentPanel';

const sidebarSections = {
    tugas: 'tugas',
    jadwal: 'jadwal',
    ujian: 'ujian',
    nilai: 'nilai',
    rekap: 'nilai',
};

export function classroomTabs(permissions) {
    return [
        ['tugas', 'Tugas'], ['materi', 'Materi'], ['pengumuman', 'Pengumuman'], ['jadwal', 'Jadwal'], ['ujian', 'Ujian'],
        ...(permissions.isTeacher ? [['anggota', 'Anggota']] : []),
        ...(permissions.viewGrades ? [['nilai', 'Penilaian']] : []),
        ...(permissions.viewRekap ? [['rekap', 'Rekap nilai']] : []),
        ...(permissions.update ? [['pengaturan', 'Pengaturan kelas']] : []),
    ];
}

export default function SubjectTasks({ kelasMapel, permissions, section = 'tugas' }) {
    const tabs = classroomTabs(permissions);
    const panels = { tugas: TasksPanel, materi: ClassroomContentPanel, pengumuman: ClassroomContentPanel, jadwal: SchedulePanel, ujian: ExamsPanel, anggota: MembersPanel, nilai: GradesPanel, rekap: RecapPanel, pengaturan: SettingsPanel };
    const Panel = panels[section];
    return <StudentLayout active={sidebarSections[section] ?? 'subjects'} title={kelasMapel.nama_kelas_mapel}><Head title={kelasMapel.nama_kelas_mapel} />
        <Link href={route('subjects.index')} className="mb-5 inline-block text-sm font-semibold text-teal-700">← Semua mata pelajaran</Link>
        <section className="hero-pattern mb-6 rounded-3xl p-6 sm:p-8"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0"><p className="text-xs font-bold uppercase tracking-widest">{kelasMapel.mapel?.nama_mapel}</p><h1 className="hero-accent mt-3 break-words text-2xl font-extrabold sm:text-3xl">{kelasMapel.nama_kelas_mapel}</h1><p className="mt-3 text-sm">{kelasMapel.pembuat?.nama_lengkap} {kelasMapel.pembuat?.gelar}</p></div><StatusBadge status={kelasMapel.status} /></div>{kelasMapel.deskripsi && <p className="mt-5 whitespace-pre-wrap break-words text-sm leading-6">{kelasMapel.deskripsi}</p>}</section>
        {kelasMapel.status === 'arsip' && <div className="mb-5"><Notice tone="info" message="Kelas diarsipkan. Data dapat dilihat; aktifkan kembali melalui pengaturan untuk melanjutkan kegiatan." /></div>}
        {permissions.classRole && <p className="mb-5 text-sm font-semibold text-teal-800">Peran di kelas ini {permissions.classRole === 'guru_pengajar' ? 'Guru Pengajar' : 'Guru Piket'}</p>}
        <nav aria-label="Menu kelas" className="mb-6 flex gap-2 overflow-x-auto border-b border-slate-200 pb-3">{tabs.map(([key, label]) => <Link key={key} href={route('subjects.section', { subject: kelasMapel.id, section: key })} aria-current={key === section ? 'page' : undefined} className={`class-tab shrink-0 rounded-xl px-4 py-3 text-sm font-bold ${key === section ? '' : 'bg-white/40 text-slate-700 hover:bg-white/65'}`}>{label}</Link>)}</nav>
        {Panel && <Panel key={`${kelasMapel.id}-${section}`} kelasMapel={kelasMapel} permissions={permissions} section={section} />}
    </StudentLayout>;
}
