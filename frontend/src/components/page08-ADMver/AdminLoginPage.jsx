import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ShieldCheck, Lock, Mail, Eye, EyeOff, ArrowRight } from 'lucide-react';
import { clearSession, login as apiLogin, adminHome } from '../../api/session.js';

export default function AdminLoginPage() {
  const navigate = useNavigate();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  // Membuka halaman ini selalu berarti masuk ulang: sesi sebelumnya dibersihkan.
  useEffect(() => { clearSession(); }, []);

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (!email.trim() || !password.trim()) {
      setError('Silakan masukkan email dan kata sandi.');
      return;
    }
    setLoading(true);
    setError('');
    try {
      const user = await apiLogin(email.trim(), password, 'admin');
      navigate(adminHome(user.role));
    } catch (err) {
      setError(err?.message || 'Email atau kata sandi salah.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="flex min-h-[calc(100vh-42px)] items-center justify-center bg-lightBg px-4 py-12">
      <div className="w-full max-w-[440px]">
        {/* Kartu Login */}
        <div className="rounded-3xl border border-accent/70 bg-white p-8 shadow-xl shadow-primary/5 sm:p-10">
          {/* Logo & Judul */}
          <div className="text-center">
            <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-secondary/10 text-secondary">
              <ShieldCheck className="h-8 w-8" />
            </div>
            <h1 className="mt-4 text-2xl font-extrabold text-primary">Portal Admin Mentlify</h1>
            <p className="mt-1.5 text-xs text-slate-500">
              Khusus staf dan administrator Universitas Maritim Raja Ali Haji
            </p>
          </div>

          {/* Form */}
          <form onSubmit={handleSubmit} className="mt-6 space-y-4">
            {error && (
              <div className="rounded-xl border border-red-200 bg-red-50 p-3 text-xs font-medium text-red-600">
                {error}
              </div>
            )}

            <div>
              <label className="mb-1.5 block text-xs font-bold text-primary">
                Email / ID Staf
              </label>
              <div className="relative">
                <input
                  type="text"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="admin@umrah.ac.id"
                  className="w-full rounded-xl border border-slate-200 bg-lightBg/60 px-4 py-2.5 pl-10 text-sm text-primary transition focus:border-secondary focus:bg-white focus:outline-none"
                />
                <Mail className="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400" />
              </div>
            </div>

            <div>
              <label className="mb-1.5 block text-xs font-bold text-primary">
                Kata Sandi
              </label>
              <div className="relative">
                <input
                  type={showPassword ? 'text' : 'password'}
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  placeholder="Masukkan kata sandi"
                  className="w-full rounded-xl border border-slate-200 bg-lightBg/60 px-4 py-2.5 pl-10 pr-10 text-sm text-primary transition focus:border-secondary focus:bg-white focus:outline-none"
                />
                <Lock className="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400" />
                <button
                  type="button"
                  onClick={() => setShowPassword(!showPassword)}
                  className="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary"
                >
                  {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                </button>
              </div>
            </div>

            <button
              type="submit"
              disabled={loading}
              className="mt-2 flex w-full items-center justify-center gap-2 rounded-xl bg-secondary py-3 text-sm font-bold text-white shadow-md transition hover:brightness-110 focus:outline-none focus:ring-2 focus:ring-secondary/50 disabled:opacity-60"
            >
              {loading ? 'Memproses...' : 'Masuk'}
              <ArrowRight className="h-4 w-4" />
            </button>
          </form>
        </div>
      </div>
    </div>
  );
}
