import { useCallback, useEffect, useState } from 'react';
import { Target } from 'lucide-react';
import SessionCardList from '../components/Page04-JadwalSesi/SessionCardList.jsx';
import KetersediaanJadwal from '../components/Page04-JadwalSesi/KetersediaanJadwal.jsx';
import RuangInteraksi from '../components/Page04-JadwalSesi/RuangInteraksi.jsx';
import AjuBandingPage from '../components/Page04-JadwalSesi/AjuBandingPage.jsx';
import ModalJadwal from '../components/Page04-JadwalSesi/ModalJadwal.jsx';
import { useDb } from '../store/db.js';
import { tokenStore } from '../api/client.js';
import { listBookings, mapApiBookingToSession } from '../api/booking.js';

export default function JadwalSesiPage({ userRole = 'mentee' }) {
    const role = userRole === 'mentor' ? 'mentor' : 'mentee';
    const isBackend = Boolean(tokenStore.get());
    const database = useDb();
    const [activeView, setActiveView] = useState('daftar-jadwal');
    const [ruangInteraksiView, setRuangInteraksiView] = useState('ruang-tunggu'); // 'ruang-tunggu' | 'obrolan'
    // Modal membawa sesi yang sedang dipilih: { jenis: 'batalkan' | 'tolak' | 'konfirmasi', sessionId }
    const [modalAktif, setModalAktif] = useState(null);
    const [meetLink, setMeetLink] = useState('');
    const [toast, setToast] = useState('');
    const [serverBookings, setServerBookings] = useState(isBackend ? [] : null);

    const refreshBookings = useCallback(async () => {
        if (!tokenStore.get()) return;
        try {
            const res = await listBookings(role);
            const raw = Array.isArray(res?.data) ? res.data : [];
            setServerBookings(raw.map(mapApiBookingToSession));
        } catch {
            // Biarkan daftar aman jika jaringan sementara bermasalah
        }
    }, [role]);

    useEffect(() => {
        if (!isBackend) {
            setServerBookings(null);
            return undefined;
        }
        refreshBookings();
        const timer = setInterval(refreshBookings, 10000);
        return () => clearInterval(timer);
    }, [isBackend, refreshBookings]);

    // toast otomatis hilang
    useEffect(() => {
        if (!toast) return undefined;
        const t = setTimeout(() => setToast(''), 3200);
        return () => clearTimeout(t);
    }, [toast]);

    const bukaModal = (jenis, sessionId) => {
        if (jenis === 'banding') {
            setActiveView('aju-banding');
            return;
        }
        setModalAktif({ jenis, sessionId });
    };
    const tutupModal = () => setModalAktif(null);

    const handleNavigateRuangInteraksi = (targetView, link) => {
        setRuangInteraksiView(targetView);
        setMeetLink(link || '');
        setActiveView('ruang-interaksi');
    };

    const activePool = isBackend ? serverBookings || [] : database.sessions;
    const sesiModal = modalAktif ? activePool.find((x) => x.id === modalAktif.sessionId) : null;

    return (
        <div className="min-h-screen bg-lightBg flex flex-col relative font-sans">
            {/* AREA RENDER KOMPONEN UTAMA */}
            <div className="flex-1 w-full">
                {activeView === 'daftar-jadwal' && (
                    <SessionCardList
                        role={role}
                        serverSessions={serverBookings}
                        onRefresh={refreshBookings}
                        onOpenModal={bukaModal}
                        onOpenKetersediaan={() => setActiveView('ketersediaan')}
                        onNavigateRuangInteraksi={handleNavigateRuangInteraksi}
                        onToast={setToast}
                    />
                )}
                {activeView === 'ketersediaan' && (
                    <KetersediaanJadwal onBack={() => setActiveView('daftar-jadwal')} />
                )}
                {activeView === 'ruang-interaksi' && (
                    <RuangInteraksi
                        onOpenModal={bukaModal}
                        onOpenAjuBanding={() => setActiveView('aju-banding')}
                        initialView={ruangInteraksiView}
                        meetLink={meetLink}
                        onBackToJadwal={() => setActiveView('daftar-jadwal')}
                    />
                )}
                {activeView === 'aju-banding' && (
                    <AjuBandingPage
                        onBack={() => setActiveView('ruang-interaksi')}
                        onBackToJadwal={() => setActiveView('daftar-jadwal')}
                    />
                )}
            </div>

            {/* OVERLAY MODAL JADWAL (Batalkan / Tolak / Konfirmasi) */}
            {modalAktif && sesiModal && (
                <ModalJadwal
                    modalAktif={modalAktif.jenis}
                    session={sesiModal}
                    role={role}
                    onClose={tutupModal}
                    onRefresh={refreshBookings}
                    onDone={setToast}
                />
            )}

            {toast && (
                <div
                    role="status"
                    className="fixed bottom-4 left-1/2 z-[60] flex max-w-[92vw] -translate-x-1/2 items-center gap-2 rounded-full border border-accent/70 bg-white px-4 py-2 text-xs font-semibold text-primary shadow-md"
                >
                    <Target size={14} className="shrink-0 text-secondary" />
                    {toast}
                </div>
            )}
        </div>
    );
}
