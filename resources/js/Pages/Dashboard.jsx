import Icon from "@/Components/Icon";
import { StudyBannerCarousel } from "@/Components/StudyTipsCarousel";
import StudentLayout from "@/Layouts/StudentLayout";
import { Head, Link, usePage } from "@inertiajs/react";
import { useState } from "react";

export default function Dashboard({ summaries, activities, subjects }) {
    const user = usePage().props.auth?.user;
    const [activeTab, setActiveTab] = useState("deadline");
    const [query, setQuery] = useState("");
    const normalizedQuery = query.trim().toLowerCase();
    const filteredItems =
        activeTab === "mapel"
            ? subjects.filter((subject) =>
                  subject.name.toLowerCase().includes(normalizedQuery),
              )
            : activities[activeTab].filter((task) =>
                  `${task.subject} ${task.title} ${task.due}`
                      .toLowerCase()
                      .includes(normalizedQuery),
              );
    const completed = summaries.reduce(
        (total, item) => total + item.completed,
        0,
    );
    const total = summaries.reduce((total, item) => total + item.total, 0);
    const progress = total ? Math.round((completed / total) * 100) : 0;

    return (
        <StudentLayout title="Beranda" showStudyTips={false}>
            <Head title="Beranda Siswa" />
            <div className="mb-7 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="eyebrow mb-2">Setiap langkah berarti</p>
                    <h1 className="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
                        Halo, {user?.name?.split(" ")[0] ?? "teman belajar"}{" "}
                        <span className="text-teal-600">!</span>
                    </h1>
                    <p className="mt-2 text-sm leading-6 text-slate-500">
                        Yuk, buat hari ini lebih produktif. Mulai dari satu
                        tugas dulu.
                    </p>
                </div>
            </div>

            <StudyBannerCarousel />

            <section className="surface glass-panel p-4 sm:p-6" aria-labelledby="ringkasan-belajar">
                <div className="mb-4 flex items-center justify-between gap-3">
                    <h2 id="ringkasan-belajar" className="text-base font-bold text-slate-900">
                        Ringkasan belajarmu
                    </h2>
                    <span className="text-right text-xs text-slate-500">
                        Progres penyelesaian
                    </span>
                </div>
                <div className="mb-6 grid grid-cols-3 gap-2 border-b border-beige/60 pb-6 sm:gap-4">
                    {summaries.map((summary) => (
                        <article key={summary.label} className="glass-tile rounded-xl border p-3 sm:p-5">
                            <div className="flex items-center justify-between gap-2">
                                <h3 className="min-h-8 text-[10px] font-semibold text-slate-500 sm:min-h-0 sm:text-xs">
                                    {summary.label}
                                </h3>
                                <span
                                    className={`hidden h-9 w-9 shrink-0 items-center justify-center rounded-xl sm:flex ${summary.color}`}
                                >
                                    <Icon
                                        name={summary.icon}
                                        className="h-[18px] w-[18px]"
                                    />
                                </span>
                            </div>
                            <p className="mt-1 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
                                {summary.completed}
                                <span className="ml-1 text-[10px] font-medium text-slate-400 sm:text-sm">
                                    / {summary.total}
                                </span>
                            </p>
                            <div className="mt-3 flex items-center justify-between text-[10px] sm:mt-4 sm:text-[11px]">
                                <span className="hidden text-slate-500 sm:inline">
                                    Sudah selesai
                                </span>
                                <span className="font-bold text-slate-700">
                                    {summary.total
                                        ? Math.round(
                                              (summary.completed / summary.total) *
                                                  100,
                                          )
                                        : 0}
                                    %
                                </span>
                            </div>
                            <div
                                role="progressbar"
                                aria-label={summary.label}
                                aria-valuenow={summary.completed}
                                aria-valuemin={0}
                                aria-valuemax={summary.total || 1}
                                className="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100"
                            >
                                <div
                                    className={`h-full rounded-full ${summary.bar}`}
                                    style={{
                                        width: `${summary.total ? (summary.completed / summary.total) * 100 : 0}%`,
                                    }}
                                />
                            </div>
                        </article>
                    ))}
                </div>

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(15rem,0.6fr)] xl:grid-cols-[minmax(0,1fr)_300px]">
                    <section className="min-w-0" id="aktivitas">
                        <div className="mb-5 flex items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-bold text-slate-900">
                                    Aktivitas belajar
                                </h2>
                                <p className="mt-1 text-xs text-slate-500">
                                    Tetap teratur, tetap selangkah lebih siap.
                                </p>
                            </div>
                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-slate-100 text-slate-400">
                                <Icon
                                    name="calendar"
                                    className="h-[18px] w-[18px]"
                                />
                            </span>
                        </div>
                        <label className="mb-5 flex items-center gap-3 rounded-xl border border-slate-200 bg-white/40 px-3.5 py-3 focus-within:border-teal-600 focus-within:ring-1 focus-within:ring-teal-600">
                            <Icon
                                name="search"
                                className="h-4 w-4 shrink-0 text-slate-400"
                            />
                            <span className="sr-only">
                                Cari tugas, ujian, atau mata pelajaran
                            </span>
                            <input
                                type="search"
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                placeholder="Cari tugas, ujian, atau mapel..."
                                className="w-full border-0 bg-transparent p-0 text-xs placeholder:text-slate-400 focus:ring-0"
                            />
                        </label>
                        <div
                            className="mb-5 flex gap-1 rounded-xl bg-beige/30 p-1"
                            aria-label="Filter aktivitas"
                        >
                            {[
                                ["deadline", "Deadline"],
                                ["susulan", "Susulan"],
                                ["mapel", "Mapel"],
                            ].map(([id, label]) => (
                                <button
                                    key={id}
                                    type="button"
                                    aria-pressed={activeTab === id}
                                    onClick={() => setActiveTab(id)}
                                    className={`flex-1 rounded-lg px-2 py-2.5 text-xs font-bold transition ${activeTab === id ? "bg-white/65 text-teal-800 shadow-sm" : "text-slate-500 hover:text-slate-800"}`}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                        <div aria-live="polite">
                            {filteredItems.length === 0 ? (
                                <div className="flex min-h-56 flex-col items-center justify-center gap-3 text-center">
                                    <span className="rounded-2xl bg-slate-50 p-4 text-slate-400">
                                        <Icon name="search" className="h-7 w-7" />
                                    </span>
                                    <p className="text-sm font-bold">
                                        Tidak ada hasil
                                    </p>
                                    <p className="text-xs text-slate-500">
                                        Coba gunakan kata kunci lain.
                                    </p>
                                </div>
                            ) : activeTab === "mapel" ? (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {filteredItems.map((subject) => (
                                        <Link
                                            key={subject.slug}
                                            href={route("subjects.show", {
                                                subject: subject.slug,
                                            })}
                                            className="group rounded-xl border border-slate-200 p-4 transition hover:border-teal-300 hover:bg-teal-50/30"
                                        >
                                            <span className="mb-3 inline-flex rounded-xl bg-teal-50 p-2.5 text-teal-700">
                                                <Icon name={subject.icon} />
                                            </span>
                                            <h3 className="text-sm font-bold">
                                                {subject.name}
                                            </h3>
                                            <p className="mt-1 text-xs text-slate-500">
                                                {subject.tasks} aktivitas belum
                                                selesai
                                            </p>
                                            <span className="mt-3 inline-flex items-center gap-2 text-xs font-bold text-teal-700">
                                                Lihat pelajaran
                                                <Icon
                                                    name="arrow"
                                                    className="h-3 w-3"
                                                />
                                            </span>
                                        </Link>
                                    ))}
                                </div>
                            ) : (
                                <div className="flex flex-col gap-3">
                                    {filteredItems.map((task) => (
                                        <article
                                            key={`${task.subject}-${task.title}`}
                                            className={`flex items-start gap-3 rounded-xl border p-4 transition hover:shadow-sm ${activeTab === "susulan" ? "border-rose-100 bg-rose-50/40" : "border-white/65 bg-white/35"}`}
                                        >
                                            <span
                                                className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${task.color}`}
                                            >
                                                <Icon name={task.icon} />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <p className="text-[10px] font-semibold text-slate-500">
                                                    {task.subject}
                                                </p>
                                                <h3 className="mt-1 text-sm font-bold leading-6 text-slate-800">
                                                    {task.title}
                                                </h3>
                                                <div className="mt-2 flex flex-wrap items-center gap-2">
                                                    <span className="inline-flex items-center gap-1.5 text-[11px] text-slate-500">
                                                        <Icon
                                                            name="clock"
                                                            className="h-3.5 w-3.5"
                                                        />
                                                        Tenggat: {task.due}
                                                    </span>
                                                    <span
                                                        className={`rounded-md px-2 py-1 text-[9px] font-bold ${activeTab === "susulan" ? "bg-rose-100 text-rose-700" : "bg-amber-50 text-amber-800"}`}
                                                    >
                                                        {activeTab === "susulan"
                                                            ? "Terlambat"
                                                            : "Belum selesai"}
                                                    </span>
                                                </div>
                                            </div>
                                        </article>
                                    ))}
                                </div>
                            )}
                        </div>
                        <Link
                            href={route("subjects.index")}
                            className="mt-5 flex items-center justify-center gap-2 border-t border-slate-100 pt-5 text-xs font-bold text-teal-700 hover:text-teal-900"
                        >
                            Lihat semua mata pelajaran
                            <Icon name="arrow" className="h-4 w-4" />
                        </Link>
                    </section>

                    <aside className="flex flex-col gap-5">
                        <section className="glass-tile rounded-xl border p-5">
                            <h2 className="text-sm font-bold text-slate-900">
                                Progres keseluruhan
                            </h2>
                            <p className="mt-1 text-xs text-slate-500">
                                Setiap usaha patut diapresiasi.
                            </p>
                            <div className="relative mx-auto my-6 flex h-36 w-36 items-center justify-center">
                                <svg
                                    aria-hidden="true"
                                    viewBox="0 0 120 120"
                                    className="absolute inset-0 -rotate-90"
                                >
                                    <circle
                                        cx="60"
                                        cy="60"
                                        r="52"
                                        fill="none"
                                        className="stroke-beige"
                                        strokeWidth="9"
                                    />
                                    <circle
                                        cx="60"
                                        cy="60"
                                        r="52"
                                        fill="none"
                                        className="stroke-teal-700"
                                        strokeWidth="9"
                                        strokeLinecap="round"
                                        pathLength="100"
                                        strokeDasharray={`${progress} 100`}
                                    />
                                </svg>
                                <div className="text-center">
                                    <p className="text-3xl font-extrabold tracking-tight text-slate-900">
                                        {progress}%
                                    </p>
                                    <p className="mt-1 text-[10px] text-slate-500">
                                        terselesaikan
                                    </p>
                                </div>
                            </div>
                            <div className="flex justify-between rounded-xl bg-white/40 p-3 text-xs">
                                <span className="text-slate-500">
                                    Aktivitas selesai
                                </span>
                                <span className="font-bold text-slate-800">
                                    {completed} dari {total}
                                </span>
                            </div>
                        </section>
                    </aside>
                </div>
            </section>
        </StudentLayout>
    );
}
