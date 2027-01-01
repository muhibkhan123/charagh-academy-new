import React, { useState } from 'react';
import { LogType, UserAccount } from '../types';

export const ProfileTab: React.FC<{
  currentUser: UserAccount;
  users: UserAccount[];
  setUsers: React.Dispatch<React.SetStateAction<UserAccount[]>>;
  setCurrentUser: React.Dispatch<React.SetStateAction<UserAccount | null>>;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
}> = ({ currentUser, users, setUsers, setCurrentUser, logActivity, notify }) => {
  const [name, setName] = useState(currentUser.name);
  const [email, setEmail] = useState(currentUser.email || '');
  const [phone, setPhone] = useState(currentUser.phone || '');

  const [oldPass, setOldPass] = useState('');
  const [newPass, setNewPass] = useState('');
  const [confirmPass, setConfirmPass] = useState('');

  const handleProfileSave = (e: React.FormEvent) => {
    e.preventDefault();
    const updated = { ...currentUser, name: name.trim(), email: email.trim(), phone: phone.trim() };
    setUsers(users.map((u) => (u.id === currentUser.id ? updated : u)));
    setCurrentUser(updated);
    logActivity('Updated own profile contact details.', 'info');
    notify('Profile details updated.', 'success');
  };

  const handlePasswordChange = (e: React.FormEvent) => {
    e.preventDefault();
    if (oldPass !== currentUser.password) {
      notify('Current password is incorrect.', 'error');
      return;
    }
    if (newPass.length < 3) {
      notify('New password must be at least 3 characters.', 'warning');
      return;
    }
    if (newPass !== confirmPass) {
      notify('New password confirmation does not match.', 'warning');
      return;
    }

    const updated = { ...currentUser, password: newPass };
    setUsers(users.map((u) => (u.id === currentUser.id ? updated : u)));
    setCurrentUser(updated);
    setOldPass('');
    setNewPass('');
    setConfirmPass('');
    logActivity('Updated account password.', 'info');
    notify('Password updated successfully.', 'success');
  };

  return (
    <div className="space-y-6 max-w-2xl">
      <div>
        <h2 className="text-2xl font-bold text-slate-900 tracking-tight">My Profile & Security</h2>
        <p className="text-sm text-slate-500 mt-0.5">
          Update your contact information and account password.
        </p>
      </div>

      <form onSubmit={handleProfileSave} className="bg-white border border-slate-200 rounded-xl p-6 space-y-5 text-sm">
        <div className="flex items-center gap-4 pb-4 border-b border-slate-100">
          <div className="h-14 w-14 rounded-full bg-navy-900 text-white font-bold text-xl flex items-center justify-center shrink-0">
            {currentUser.name.charAt(0).toUpperCase()}
          </div>
          <div>
            <h3 className="text-lg font-bold text-slate-900">{currentUser.name}</h3>
            <p className="text-xs text-slate-500">
              @{currentUser.username} · {currentUser.role === 'super_admin' ? 'Administrator' : currentUser.role === 'teacher' ? 'Faculty Member' : 'Student'}
            </p>
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div className="sm:col-span-2">
            <label className="block text-xs font-semibold text-slate-700 mb-1">Display Name</label>
            <input
              type="text"
              required
              value={name}
              onChange={(e) => setName(e.target.value)}
              className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">Email (for password recovery)</label>
            <input
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">Phone Number</label>
            <input
              type="text"
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
            />
          </div>
        </div>

        <button
          type="submit"
          className="px-5 py-2 bg-navy-900 hover:bg-navy-800 text-white text-xs font-semibold rounded-lg"
        >
          Save Profile
        </button>
      </form>

      <form onSubmit={handlePasswordChange} className="bg-white border border-slate-200 rounded-xl p-6 space-y-4 text-sm">
        <h3 className="text-base font-bold text-slate-900">Change Password</h3>
        <div>
          <label className="block text-xs font-semibold text-slate-700 mb-1">Current Password *</label>
          <input
            type="password"
            required
            value={oldPass}
            onChange={(e) => setOldPass(e.target.value)}
            className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
          />
        </div>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">New Password *</label>
            <input
              type="password"
              required
              value={newPass}
              onChange={(e) => setNewPass(e.target.value)}
              className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">Confirm New Password *</label>
            <input
              type="password"
              required
              value={confirmPass}
              onChange={(e) => setConfirmPass(e.target.value)}
              className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
            />
          </div>
        </div>
        <button
          type="submit"
          className="px-5 py-2 bg-navy-900 hover:bg-navy-800 text-white text-xs font-semibold rounded-lg"
        >
          Update Password
        </button>
      </form>
    </div>
  );
};
