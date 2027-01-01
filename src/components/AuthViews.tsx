import React, { useState } from 'react';
import { AlertCircle, ArrowLeft, CheckCircle2, KeyRound, ShieldCheck } from 'lucide-react';
import { AcademySettings, UserAccount } from '../types';
import { AcademyLogo } from './UI';
import { VALID_LICENSE_KEY } from '../utils/helpers';

export const LicenseScreen: React.FC<{
  settings: AcademySettings;
  onActivate: (key: string) => void;
}> = ({ settings, onActivate }) => {
  const [keyInput, setKeyInput] = useState('');
  const [error, setError] = useState('');

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const trimmed = keyInput.trim();
    if (trimmed === VALID_LICENSE_KEY) {
      setError('');
      onActivate(trimmed);
    } else {
      setError('Invalid license key. Please verify the key with your academy administrator.');
    }
  };

  return (
    <div className="min-h-screen bg-slate-900 flex items-center justify-center p-4">
      <div className="bg-slate-800 text-white p-8 rounded-2xl shadow-2xl max-w-md w-full border border-slate-700 space-y-6">
        <div className="text-center">
          <div className="mx-auto h-16 w-16 bg-slate-700/70 rounded-full flex items-center justify-center text-gold-400 mb-4">
            <KeyRound size={30} />
          </div>
          <h1 className="text-2xl font-bold tracking-tight">Activation Required</h1>
          <p className="text-slate-300 text-sm mt-1">
            Enter a valid device license key to unlock {settings.name}.
          </p>
        </div>

        {error && (
          <div className="bg-rose-500/15 text-rose-200 border border-rose-500/30 text-xs p-3 rounded-xl flex items-center gap-2">
            <AlertCircle size={15} className="shrink-0" />
            <span>{error}</span>
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-4">
          <div>
            <label className="block text-xs font-medium text-slate-300 mb-1.5">Product License Key</label>
            <input
              type="text"
              required
              value={keyInput}
              onChange={(e) => setKeyInput(e.target.value)}
              placeholder="TCA-XXXX-XXXX-XXXX-XXXX"
              className="w-full bg-slate-900 text-white border border-slate-600 rounded-lg px-3.5 py-3 text-center font-mono text-sm tracking-wide outline-none focus:ring-2 focus:ring-gold-400 uppercase"
            />
          </div>
          <button
            type="submit"
            className="w-full bg-navy-800 hover:bg-navy-700 text-white py-3 rounded-lg font-semibold text-sm transition-colors"
          >
            Activate License
          </button>
        </form>

        <p className="text-xs text-slate-400 text-center border-t border-slate-700 pt-4">
          Default key: <span className="font-mono text-slate-200">{VALID_LICENSE_KEY}</span>
        </p>
      </div>
    </div>
  );
};

export const LoginScreen: React.FC<{
  settings: AcademySettings;
  users: UserAccount[];
  onLoginSuccess: (user: UserAccount) => void;
  onResetPassword: (username: string, newPassword: string) => void;
}> = ({ settings, users, onLoginSuccess, onResetPassword }) => {
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [captcha, setCaptcha] = useState('');
  const [nums, setNums] = useState(() => ({
    a: Math.floor(Math.random() * 9) + 1,
    b: Math.floor(Math.random() * 9) + 1,
  }));
  const [error, setError] = useState('');

  const [mode, setMode] = useState<'login' | 'forgot'>('login');
  const [forgotUser, setForgotUser] = useState('');
  const [forgotVerify, setForgotVerify] = useState('');
  const [forgotNewPass, setForgotNewPass] = useState('');
  const [forgotFeedback, setForgotFeedback] = useState<{ text: string; type: 'success' | 'error' } | null>(null);

  const refreshCaptcha = () => {
    setNums({
      a: Math.floor(Math.random() * 9) + 1,
      b: Math.floor(Math.random() * 9) + 1,
    });
    setCaptcha('');
  };

  const handleLogin = (e: React.FormEvent) => {
    e.preventDefault();
    if (parseInt(captcha, 10) !== nums.a + nums.b) {
      setError('Incorrect security sum. Please try again.');
      refreshCaptcha();
      return;
    }

    const found = users.find((u) => u.username.toLowerCase() === username.trim().toLowerCase() && u.password === password);
    if (!found) {
      setError('Invalid username or password.');
      refreshCaptcha();
      return;
    }
    if (found.active === false) {
      setError('This account has been deactivated. Contact the administrator.');
      return;
    }
    setError('');
    onLoginSuccess(found);
  };

  const handleForgotSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const target = users.find((u) => u.username.toLowerCase() === forgotUser.trim().toLowerCase());
    if (!target) {
      setForgotFeedback({ text: 'No account found with that username.', type: 'error' });
      return;
    }

    const verifyVal = forgotVerify.trim().toLowerCase();
    const matchesEmail = Boolean(target.email && target.email.toLowerCase() === verifyVal);
    const matchesPhone = Boolean(target.phone && target.phone.replace(/\s+/g, '') === verifyVal.replace(/\s+/g, ''));
    const matchesRecovery = Boolean(settings.recoveryKey && verifyVal === settings.recoveryKey.toLowerCase());

    if (!matchesEmail && !matchesPhone && !matchesRecovery) {
      setForgotFeedback({
        text: 'Verification failed. Enter your registered email, phone number, or academy recovery key.',
        type: 'error',
      });
      return;
    }

    if (forgotNewPass.trim().length < 3) {
      setForgotFeedback({ text: 'New password must be at least 3 characters.', type: 'error' });
      return;
    }

    onResetPassword(target.username, forgotNewPass.trim());
    setForgotFeedback({ text: 'Password updated. You can now sign in with your new password.', type: 'success' });
    setForgotUser('');
    setForgotVerify('');
    setForgotNewPass('');
  };

  const fillDemo = (user: string, pass: string) => {
    setMode('login');
    setUsername(user);
    setPassword(pass);
    setCaptcha(String(nums.a + nums.b));
    setError('');
  };

  return (
    <div className="min-h-screen bg-slate-50 flex items-center justify-center p-4 md:p-8">
      <div className="w-full max-w-4xl bg-white border border-slate-200 rounded-2xl overflow-hidden grid grid-cols-1 md:grid-cols-12 shadow-sm">
        {/* Left brand panel */}
        <div className="md:col-span-5 bg-navy-900 text-white p-8 flex flex-col justify-between">
          <div>
            <AcademyLogo src={settings.logo} alt={settings.name} className="h-20 w-20 border-2 border-white/20" />
            <h1 className="text-2xl font-bold tracking-tight mt-6 text-balance">{settings.name}</h1>
            <p className="text-sm text-blue-100/90 mt-2 leading-relaxed">{settings.tagline}</p>
          </div>

          <div className="mt-10 pt-6 border-t border-white/15 space-y-3">
            <p className="text-xs font-medium text-blue-200">Quick role access</p>
            <div className="flex flex-col gap-2">
              <button
                type="button"
                onClick={() => fillDemo('admin', '123')}
                className="w-full text-left px-3 py-2 rounded-lg bg-white/10 hover:bg-white/15 text-xs font-medium transition-colors flex items-center justify-between"
              >
                <span>Administrator</span>
                <span className="font-mono text-blue-200">admin</span>
              </button>
              <button
                type="button"
                onClick={() => fillDemo('teacher', '123')}
                className="w-full text-left px-3 py-2 rounded-lg bg-white/10 hover:bg-white/15 text-xs font-medium transition-colors flex items-center justify-between"
              >
                <span>Faculty Member</span>
                <span className="font-mono text-blue-200">teacher</span>
              </button>
              <button
                type="button"
                onClick={() => fillDemo('std_1001', '123')}
                className="w-full text-left px-3 py-2 rounded-lg bg-white/10 hover:bg-white/15 text-xs font-medium transition-colors flex items-center justify-between"
              >
                <span>Student Portal</span>
                <span className="font-mono text-blue-200">std_1001</span>
              </button>
            </div>
            <p className="text-[11px] text-blue-200/80 pt-1">
              {settings.address} · {settings.mobile}
            </p>
          </div>
        </div>

        {/* Right form panel */}
        <div className="md:col-span-7 p-8 md:p-10 flex flex-col justify-center">
          {mode === 'login' ? (
            <>
              <div className="mb-6">
                <div className="inline-flex items-center gap-2 text-xs font-semibold text-navy-900 mb-2">
                  <ShieldCheck size={15} />
                  <span>Management & Student Portal</span>
                </div>
                <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Sign in to your account</h2>
                <p className="text-sm text-slate-500 mt-1">
                  Enter your credentials and complete the verification sum.
                </p>
              </div>

              <form onSubmit={handleLogin} className="space-y-4">
                {error && (
                  <div className="bg-rose-50 border border-rose-200 text-rose-700 text-xs px-3.5 py-2.5 rounded-lg flex items-center gap-2">
                    <AlertCircle size={15} className="shrink-0" />
                    <span>{error}</span>
                  </div>
                )}

                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">Username</label>
                  <input
                    type="text"
                    required
                    value={username}
                    onChange={(e) => setUsername(e.target.value)}
                    placeholder="e.g. admin or std_1001"
                    className="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-navy-800/20 focus:border-navy-900"
                  />
                </div>

                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">Password</label>
                  <input
                    type="password"
                    required
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    placeholder="Enter your password"
                    className="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-navy-800/20 focus:border-navy-900"
                  />
                </div>

                <div className="flex items-center justify-between gap-4 bg-slate-50 border border-slate-200 rounded-lg px-4 py-3">
                  <label htmlFor="captcha-input" className="text-sm font-medium text-slate-700 tabular-nums">
                    Security Check: <strong className="font-mono">{nums.a} + {nums.b} = ?</strong>
                  </label>
                  <input
                    id="captcha-input"
                    type="number"
                    required
                    value={captcha}
                    onChange={(e) => setCaptcha(e.target.value)}
                    placeholder="Sum"
                    className="w-24 px-3 py-1.5 border border-slate-300 bg-white rounded-lg text-center font-mono text-sm outline-none focus:ring-2 focus:ring-navy-800/20 focus:border-navy-900"
                  />
                </div>

                <button
                  type="submit"
                  className="w-full bg-navy-900 hover:bg-navy-800 text-white py-2.5 rounded-lg text-sm font-semibold transition-colors"
                >
                  Sign In
                </button>
              </form>

              <div className="mt-5 flex items-center justify-between text-xs text-slate-500">
                <button
                  type="button"
                  onClick={() => {
                    setMode('forgot');
                    setForgotFeedback(null);
                    setError('');
                  }}
                  className="font-semibold text-navy-900 hover:underline"
                >
                  Forgot password?
                </button>
                <span>&copy; {new Date().getFullYear()} {settings.name}</span>
              </div>
            </>
          ) : (
            <>
              <button
                type="button"
                onClick={() => setMode('login')}
                className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-slate-800 mb-5 self-start"
              >
                <ArrowLeft size={14} /> Back to sign in
              </button>
              <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Reset Password</h2>
              <p className="text-sm text-slate-500 mt-1 mb-6">
                Verify your identity using your registered email, phone number, or academy recovery key.
              </p>

              <form onSubmit={handleForgotSubmit} className="space-y-4">
                {forgotFeedback && (
                  <div
                    className={`text-xs px-3.5 py-2.5 rounded-lg border flex items-center gap-2 ${
                      forgotFeedback.type === 'success'
                        ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                        : 'bg-rose-50 border-rose-200 text-rose-700'
                    }`}
                  >
                    {forgotFeedback.type === 'success' ? (
                      <CheckCircle2 size={15} className="shrink-0" />
                    ) : (
                      <AlertCircle size={15} className="shrink-0" />
                    )}
                    <span>{forgotFeedback.text}</span>
                  </div>
                )}

                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">Username</label>
                  <input
                    type="text"
                    required
                    value={forgotUser}
                    onChange={(e) => setForgotUser(e.target.value)}
                    placeholder="Enter your username"
                    className="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-navy-800/20 focus:border-navy-900"
                  />
                </div>

                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Registered Email, Phone, or Recovery Key
                  </label>
                  <input
                    type="text"
                    required
                    value={forgotVerify}
                    onChange={(e) => setForgotVerify(e.target.value)}
                    placeholder="e.g. admin@tca.edu or +92 300 1234567"
                    className="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-navy-800/20 focus:border-navy-900"
                  />
                </div>

                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">New Password</label>
                  <input
                    type="password"
                    required
                    minLength={3}
                    value={forgotNewPass}
                    onChange={(e) => setForgotNewPass(e.target.value)}
                    placeholder="Enter new password"
                    className="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-navy-800/20 focus:border-navy-900"
                  />
                </div>

                <button
                  type="submit"
                  className="w-full bg-navy-900 hover:bg-navy-800 text-white py-2.5 rounded-lg text-sm font-semibold transition-colors"
                >
                  Reset Password
                </button>
              </form>
            </>
          )}
        </div>
      </div>
    </div>
  );
};
