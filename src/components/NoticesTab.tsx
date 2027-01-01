import React, { useMemo, useState } from 'react';
import { Edit, Pin, Plus, Printer, Trash2 } from 'lucide-react';
import {
  AcademyNotice,
  AcademySettings,
  ConfirmOptions,
  CourseItem,
  LogType,
  NoticeAudience,
  NoticePriority,
  UserAccount,
} from '../types';
import { hasPerm, todayISO } from '../utils/helpers';
import { AcademyLogo, EmptyState, Modal } from './UI';

const AUDIENCES: NoticeAudience[] = ['Everyone', 'Students', 'Faculty', 'Course'];
const PRIORITIES: NoticePriority[] = ['Normal', 'Important', 'Urgent'];

export const NoticesTab: React.FC<{
  notices: AcademyNotice[];
  setNotices: React.Dispatch<React.SetStateAction<AcademyNotice[]>>;
  courses: CourseItem[];
  settings: AcademySettings;
  currentUser: UserAccount;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  notices,
  setNotices,
  courses,
  settings,
  currentUser,
  logActivity,
  notify,
  confirmAction,
}) => {
  const canWrite = hasPerm(currentUser, 'noticesWrite');
  const [audienceFilter, setAudienceFilter] = useState<'All' | NoticeAudience>('All');
  const [priorityFilter, setPriorityFilter] = useState<'All' | NoticePriority>('All');
  const [showModal, setShowModal] = useState(false);
  const [printNotice, setPrintNotice] = useState<AcademyNotice | null>(null);

  const [form, setForm] = useState({
    id: null as number | null,
    title: '',
    body: '',
    audience: 'Everyone' as NoticeAudience,
    targetCourse: courses[0]?.name || 'Computer Science',
    priority: 'Normal' as NoticePriority,
    pinned: false,
  });

  const filtered = useMemo(() => {
    return [...notices]
      .filter((n) => {
        if (audienceFilter !== 'All' && n.audience !== audienceFilter) return false;
        if (priorityFilter !== 'All' && n.priority !== priorityFilter) return false;
        return true;
      })
      .sort((a, b) => {
        if (a.pinned !== b.pinned) return a.pinned ? -1 : 1;
        return b.date.localeCompare(a.date);
      });
  }, [notices, audienceFilter, priorityFilter]);

  const openNew = () => {
    setForm({
      id: null,
      title: '',
      body: '',
      audience: 'Everyone',
      targetCourse: courses[0]?.name || 'Computer Science',
      priority: 'Normal',
      pinned: false,
    });
    setShowModal(true);
  };

  const openEdit = (n: AcademyNotice) => {
    setForm({
      id: n.id,
      title: n.title,
      body: n.body,
      audience: n.audience,
      targetCourse: n.targetCourse || courses[0]?.name || 'Computer Science',
      priority: n.priority,
      pinned: n.pinned,
    });
    setShowModal(true);
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    if (!form.title.trim() || !form.body.trim()) return;
    if (form.id !== null) {
      setNotices((prev) =>
        prev.map((n) =>
          n.id === form.id
            ? {
                ...n,
                title: form.title.trim(),
                body: form.body.trim(),
                audience: form.audience,
                targetCourse: form.audience === 'Course' ? form.targetCourse : undefined,
                priority: form.priority,
                pinned: form.pinned,
              }
            : n
        )
      );
      logActivity(`Updated notice: ${form.title.trim()}`, 'info');
      notify('Notice updated.', 'success');
    } else {
      const nextId = notices.length > 0 ? Math.max(...notices.map((n) => n.id)) + 1 : 8001;
      setNotices((prev) => [
        {
          id: nextId,
          title: form.title.trim(),
          body: form.body.trim(),
          audience: form.audience,
          targetCourse: form.audience === 'Course' ? form.targetCourse : undefined,
          priority: form.priority,
          pinned: form.pinned,
          date: todayISO(),
          author: currentUser.name,
        },
        ...prev,
      ]);
      logActivity(`Published notice: ${form.title.trim()} (${form.audience})`, 'success');
      notify('Notice published.', 'success');
    }
    setShowModal(false);
  };

  const togglePin = (n: AcademyNotice) => {
    setNotices((prev) => prev.map((item) => (item.id === n.id ? { ...item, pinned: !item.pinned } : item)));
    notify(n.pinned ? 'Notice unpinned.' : 'Notice pinned to top.', 'info');
  };

  const handleDelete = (n: AcademyNotice) => {
    confirmAction({
      title: 'Delete notice?',
      message: `Remove "${n.title}" from the notice board?`,
      confirmLabel: 'Delete',
      danger: true,
      onConfirm: () => {
        setNotices((prev) => prev.filter((item) => item.id !== n.id));
        logActivity(`Deleted notice: ${n.title}`, 'warning');
        notify('Notice deleted.', 'info');
      },
    });
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Notice Board & Circulars</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Publish targeted announcements for everyone, students, faculty, or a specific course with printable circulars.
          </p>
        </div>
        {canWrite && (
          <button
            type="button"
            onClick={openNew}
            className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap self-start sm:self-auto"
          >
            <Plus size={15} /> Publish Notice
          </button>
        )}
      </div>

      <div className="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-lg overflow-x-auto">
          {(['All', ...AUDIENCES] as const).map((aud) => (
            <button
              key={aud}
              type="button"
              onClick={() => setAudienceFilter(aud)}
              className={`px-3 py-1 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
                audienceFilter === aud ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              {aud}
            </button>
          ))}
        </div>
        <select
          value={priorityFilter}
          onChange={(e) => setPriorityFilter(e.target.value as 'All' | NoticePriority)}
          className="px-3 py-1.5 border border-slate-300 rounded-lg text-xs font-semibold bg-white text-slate-700"
        >
          <option value="All">All Priorities</option>
          {PRIORITIES.map((p) => (
            <option key={p} value={p}>
              {p}
            </option>
          ))}
        </select>
      </div>

      {filtered.length === 0 ? (
        <div className="bg-white border border-slate-200 rounded-xl">
          <EmptyState
            title="No announcements found"
            description="Post exam schedules, holiday circulars, or urgent alerts for students and staff."
            actionLabel={canWrite ? 'Publish First Notice' : undefined}
            onAction={canWrite ? openNew : undefined}
          />
        </div>
      ) : (
        <div className="space-y-3">
          {filtered.map((n) => {
            const priorityColor =
              n.priority === 'Urgent'
                ? 'text-rose-700'
                : n.priority === 'Important'
                  ? 'text-amber-700'
                  : 'text-slate-500';
            return (
              <div key={n.id} className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2 text-xs">
                    {n.pinned && (
                      <span className="inline-flex items-center gap-1 font-semibold text-gold-600">
                        <Pin size={12} /> Pinned
                      </span>
                    )}
                    {n.pinned && <span className="text-slate-300">·</span>}
                    <span className={`font-semibold ${priorityColor}`}>{n.priority}</span>
                    <span className="text-slate-300">·</span>
                    <span className="text-slate-600">
                      Audience: <strong>{n.audience === 'Course' ? n.targetCourse : n.audience}</strong>
                    </span>
                    <span className="text-slate-300">·</span>
                    <span className="font-mono text-slate-500">{n.date}</span>
                  </div>
                  <h3 className="text-base font-bold text-slate-900 mt-1.5">{n.title}</h3>
                  <p className="text-sm text-slate-600 mt-1.5 whitespace-pre-wrap leading-relaxed">{n.body}</p>
                  <p className="text-[11px] text-slate-400 mt-2.5">Posted by {n.author}</p>
                </div>

                <div className="flex items-center gap-1 shrink-0">
                  <button
                    type="button"
                    onClick={() => setPrintNotice(n)}
                    className="p-1.5 text-slate-500 hover:text-navy-900 hover:bg-slate-100 rounded-lg"
                    title="Print Circular"
                  >
                    <Printer size={15} />
                  </button>
                  {canWrite && (
                    <>
                      <button
                        type="button"
                        onClick={() => togglePin(n)}
                        className={`p-1.5 rounded-lg ${
                          n.pinned ? 'text-gold-600 bg-gold-50' : 'text-slate-400 hover:text-gold-600 hover:bg-gold-50'
                        }`}
                        title={n.pinned ? 'Unpin' : 'Pin notice'}
                      >
                        <Pin size={15} />
                      </button>
                      <button
                        type="button"
                        onClick={() => openEdit(n)}
                        className="p-1.5 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                        title="Edit"
                      >
                        <Edit size={15} />
                      </button>
                      <button
                        type="button"
                        onClick={() => handleDelete(n)}
                        className="p-1.5 text-slate-400 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                        title="Delete"
                      >
                        <Trash2 size={15} />
                      </button>
                    </>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      )}

      {showModal && (
        <Modal
          title={form.id ? 'Edit Notice' : 'Publish New Notice'}
          onClose={() => setShowModal(false)}
          size="md"
          footer={
            <>
              <button
                type="button"
                onClick={() => setShowModal(false)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="notice-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
              >
                Publish Notice
              </button>
            </>
          }
        >
          <form id="notice-form" onSubmit={handleSave} className="space-y-4 text-sm">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Notice Heading *</label>
              <input
                type="text"
                required
                value={form.title}
                onChange={(e) => setForm({ ...form, title: e.target.value })}
                placeholder="e.g. Mid-Term Examination Schedule Announced"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg"
              />
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Audience</label>
                <select
                  value={form.audience}
                  onChange={(e) => setForm({ ...form, audience: e.target.value as NoticeAudience })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs"
                >
                  {AUDIENCES.map((a) => (
                    <option key={a} value={a}>
                      {a}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Priority</label>
                <select
                  value={form.priority}
                  onChange={(e) => setForm({ ...form, priority: e.target.value as NoticePriority })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs"
                >
                  {PRIORITIES.map((p) => (
                    <option key={p} value={p}>
                      {p}
                    </option>
                  ))}
                </select>
              </div>
            </div>
            {form.audience === 'Course' && (
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Target Course</label>
                <select
                  value={form.targetCourse}
                  onChange={(e) => setForm({ ...form, targetCourse: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs"
                >
                  {courses.map((c) => (
                    <option key={c.id} value={c.name}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>
            )}
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Message Body *</label>
              <textarea
                rows={5}
                required
                value={form.body}
                onChange={(e) => setForm({ ...form, body: e.target.value })}
                placeholder="Write the full circular or announcement details..."
                className="w-full px-3 py-2 border border-slate-300 rounded-lg resize-none"
              />
            </div>
            <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
              <input
                type="checkbox"
                checked={form.pinned}
                onChange={(e) => setForm({ ...form, pinned: e.target.checked })}
                className="rounded border-slate-300 text-navy-900"
              />
              Pin this notice to the top of dashboards
            </label>
          </form>
        </Modal>
      )}

      {printNotice && (
        <Modal
          title="Official Academy Circular"
          subtitle={`Ref #N-${printNotice.id} · ${printNotice.date}`}
          onClose={() => setPrintNotice(null)}
          size="xl"
          printFriendly
          footer={
            <>
              <button
                type="button"
                onClick={() => setPrintNotice(null)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Close
              </button>
              <button
                type="button"
                onClick={() => window.print()}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
              >
                <Printer size={14} /> Print Circular
              </button>
            </>
          }
        >
          <div className="bg-white p-8 border border-slate-200 rounded-xl print-surface">
            <div className="flex items-start justify-between border-b-2 border-navy-900 pb-5 mb-6">
              <div className="flex items-center gap-3">
                <AcademyLogo src={settings.logo} alt={settings.name} className="h-14 w-14 border border-slate-200" />
                <div>
                  <h2 className="text-xl font-bold text-slate-900">{settings.name}</h2>
                  <p className="text-xs text-slate-500">{settings.tagline}</p>
                  <p className="text-xs text-slate-500 mt-0.5">
                    {settings.address} · {settings.mobile}
                  </p>
                </div>
              </div>
              <div className="text-right text-xs tabular-nums">
                <p className="font-semibold text-navy-900">Official Circular</p>
                <p className="font-mono text-slate-500 mt-1">Ref: TCA-{printNotice.id}</p>
                <p className="text-slate-500 mt-0.5">{printNotice.date}</p>
              </div>
            </div>

            <p className="text-xs font-semibold text-slate-500 uppercase tracking-wide">
              To: {printNotice.audience === 'Course' ? `${printNotice.targetCourse} Students` : printNotice.audience}
              {printNotice.priority !== 'Normal' ? ` · ${printNotice.priority}` : ''}
            </p>
            <h3 className="text-xl font-bold text-slate-900 mt-2 mb-4">{printNotice.title}</h3>
            <p className="text-sm text-slate-700 leading-relaxed whitespace-pre-wrap">{printNotice.body}</p>

            <div className="mt-14 pt-6 border-t border-slate-200 flex justify-between items-end text-xs text-slate-600">
              <span>Issued by: {printNotice.author}</span>
              <span className="w-44 border-t border-slate-400 pt-2 text-center font-medium">
                Principal / Administration
              </span>
            </div>
          </div>
        </Modal>
      )}
    </div>
  );
};
