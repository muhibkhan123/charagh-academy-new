import React, { useMemo, useState } from 'react';
import { Copy, Edit, Plus, Search, Trash2, UserCheck } from 'lucide-react';
import {
  ConfirmOptions,
  CourseItem,
  InquiryLead,
  InquirySource,
  InquiryStatus,
  LogType,
  UserAccount,
} from '../types';
import { copyToClipboard, hasPerm, todayISO } from '../utils/helpers';
import { EmptyState, Modal, StatCard } from './UI';

const SOURCES: InquirySource[] = ['Walk-in', 'Phone Call', 'WhatsApp', 'Social Media', 'Referral', 'Website'];
const STATUSES: InquiryStatus[] = ['New', 'Follow-up', 'Trial Class', 'Converted', 'Lost'];

export const InquiriesTab: React.FC<{
  inquiries: InquiryLead[];
  setInquiries: React.Dispatch<React.SetStateAction<InquiryLead[]>>;
  courses: CourseItem[];
  currentUser: UserAccount;
  onConvertLead: (lead: InquiryLead) => void;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  inquiries,
  setInquiries,
  courses,
  currentUser,
  onConvertLead,
  logActivity,
  notify,
  confirmAction,
}) => {
  const canWrite = hasPerm(currentUser, 'inquiriesWrite');
  const today = todayISO();

  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState<'All' | InquiryStatus>('All');
  const [showModal, setShowModal] = useState(false);

  const [form, setForm] = useState<{
    id: number | null;
    name: string;
    phone: string;
    email: string;
    course: string;
    source: InquirySource;
    status: InquiryStatus;
    followUpDate: string;
    notes: string;
    assignedTo: string;
  }>({
    id: null,
    name: '',
    phone: '',
    email: '',
    course: courses[0]?.name || 'Computer Science',
    source: 'Walk-in',
    status: 'New',
    followUpDate: today,
    notes: '',
    assignedTo: currentUser.name,
  });

  const filtered = useMemo(() => {
    const term = search.trim().toLowerCase();
    return inquiries
      .filter((lead) => {
        const matchStatus = statusFilter === 'All' || lead.status === statusFilter;
        const matchSearch =
          !term ||
          lead.name.toLowerCase().includes(term) ||
          lead.phone.toLowerCase().includes(term) ||
          lead.course.toLowerCase().includes(term);
        return matchStatus && matchSearch;
      })
      .sort((a, b) => a.followUpDate.localeCompare(b.followUpDate));
  }, [inquiries, search, statusFilter]);

  const stats = useMemo(() => {
    const total = inquiries.length;
    const dueToday = inquiries.filter(
      (i) => i.status !== 'Converted' && i.status !== 'Lost' && i.followUpDate <= today
    ).length;
    const converted = inquiries.filter((i) => i.status === 'Converted').length;
    const rate = total > 0 ? ((converted / total) * 100).toFixed(0) : '0';
    return { total, dueToday, converted, rate };
  }, [inquiries, today]);

  const openNew = () => {
    setForm({
      id: null,
      name: '',
      phone: '',
      email: '',
      course: courses[0]?.name || 'Computer Science',
      source: 'Walk-in',
      status: 'New',
      followUpDate: today,
      notes: '',
      assignedTo: currentUser.name,
    });
    setShowModal(true);
  };

  const openEdit = (lead: InquiryLead) => {
    setForm({
      id: lead.id,
      name: lead.name,
      phone: lead.phone,
      email: lead.email || '',
      course: lead.course,
      source: lead.source,
      status: lead.status,
      followUpDate: lead.followUpDate,
      notes: lead.notes || '',
      assignedTo: lead.assignedTo || currentUser.name,
    });
    setShowModal(true);
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    if (form.id !== null) {
      setInquiries((prev) =>
        prev.map((i) =>
          i.id === form.id
            ? {
                ...i,
                name: form.name.trim(),
                phone: form.phone.trim(),
                email: form.email.trim(),
                course: form.course,
                source: form.source,
                status: form.status,
                followUpDate: form.followUpDate,
                notes: form.notes.trim(),
                assignedTo: form.assignedTo.trim(),
              }
            : i
        )
      );
      logActivity(`Updated inquiry lead: ${form.name.trim()}`, 'info');
      notify('Inquiry updated.', 'success');
    } else {
      const nextId = inquiries.length > 0 ? Math.max(...inquiries.map((i) => i.id)) + 1 : 3001;
      setInquiries((prev) => [
        {
          id: nextId,
          name: form.name.trim(),
          phone: form.phone.trim(),
          email: form.email.trim(),
          course: form.course,
          source: form.source,
          status: form.status,
          followUpDate: form.followUpDate,
          createdDate: today,
          notes: form.notes.trim(),
          assignedTo: form.assignedTo.trim(),
        },
        ...prev,
      ]);
      logActivity(`Added admissions inquiry: ${form.name.trim()} (${form.course})`, 'success');
      notify('Inquiry added.', 'success');
    }
    setShowModal(false);
  };

  const handleDelete = (lead: InquiryLead) => {
    confirmAction({
      title: 'Delete inquiry lead?',
      message: `Remove ${lead.name} from the admissions pipeline?`,
      confirmLabel: 'Delete',
      danger: true,
      onConfirm: () => {
        setInquiries((prev) => prev.filter((i) => i.id !== lead.id));
        logActivity(`Deleted inquiry lead: ${lead.name}`, 'warning');
        notify('Inquiry deleted.', 'info');
      },
    });
  };

  const handleCopyFollowUp = async (lead: InquiryLead) => {
    const ok = await copyToClipboard(
      `Assalam-o-Alaikum ${lead.name}, thank you for contacting us about ${lead.course}. Let us know if you would like to visit for a free demo session or finalize your admission!`
    );
    notify(ok ? 'Follow-up message copied.' : 'Could not copy message.', ok ? 'success' : 'error');
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Admissions & Inquiries</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Track prospective students, schedule follow-ups, and convert leads into enrolled students in one click.
          </p>
        </div>
        {canWrite && (
          <button
            type="button"
            onClick={openNew}
            className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap shrink-0 self-start sm:self-auto"
          >
            <Plus size={15} /> Add Inquiry
          </button>
        )}
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <StatCard label="Total Leads" value={String(stats.total)} detail={`${stats.converted} converted`} />
        <StatCard
          label="Follow-ups Due"
          value={String(stats.dueToday)}
          detail="Due today or overdue"
          tone={stats.dueToday > 0 ? 'warning' : 'positive'}
        />
        <StatCard label="Conversion Rate" value={`${stats.rate}%`} detail="Leads enrolled as students" tone="positive" />
      </div>

      <div className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col lg:flex-row gap-3">
        <div className="relative flex-1">
          <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search lead name, phone, or course..."
            className="w-full pl-9 pr-3 py-2 border border-slate-300 rounded-lg text-sm bg-slate-50/70 outline-none focus:bg-white focus:border-navy-900"
          />
        </div>
        <div className="flex items-center gap-1 overflow-x-auto p-1 bg-slate-100 rounded-lg">
          {(['All', ...STATUSES] as const).map((st) => (
            <button
              key={st}
              type="button"
              onClick={() => setStatusFilter(st)}
              className={`px-3 py-1 text-xs font-semibold rounded-md transition-colors whitespace-nowrap shrink-0 ${
                statusFilter === st ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              {st}
            </button>
          ))}
        </div>
      </div>

      <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
        {filtered.length === 0 ? (
          <EmptyState
            title="No inquiries match"
            description="Record walk-ins, phone calls, and social media leads to grow admissions."
            actionLabel={canWrite ? 'Add First Inquiry' : undefined}
            onAction={canWrite ? openNew : undefined}
          />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                <tr>
                  <th className="py-3 px-5 font-semibold">Prospect</th>
                  <th className="py-3 px-4 font-semibold">Interested Course</th>
                  <th className="py-3 px-4 font-semibold">Source</th>
                  <th className="py-3 px-4 font-semibold">Follow-up</th>
                  <th className="py-3 px-4 font-semibold">Status</th>
                  <th className="py-3 px-5 font-semibold text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 tabular-nums">
                {filtered.map((lead) => {
                  const isDue = lead.status !== 'Converted' && lead.status !== 'Lost' && lead.followUpDate <= today;
                  const statusColor =
                    lead.status === 'Converted'
                      ? 'text-emerald-700'
                      : lead.status === 'Lost'
                        ? 'text-slate-400'
                        : lead.status === 'Trial Class'
                          ? 'text-navy-700'
                          : lead.status === 'Follow-up'
                            ? 'text-amber-700'
                            : 'text-slate-800';
                  return (
                    <tr key={lead.id} className="hover:bg-slate-50/70">
                      <td className="py-3 px-5">
                        <div className="font-semibold text-slate-900">{lead.name}</div>
                        <div className="text-xs font-mono text-slate-500">{lead.phone}</div>
                      </td>
                      <td className="py-3 px-4 text-xs text-slate-700">{lead.course}</td>
                      <td className="py-3 px-4 text-xs text-slate-500">{lead.source}</td>
                      <td className={`py-3 px-4 font-mono text-xs ${isDue ? 'font-bold text-amber-700' : 'text-slate-600'}`}>
                        {lead.followUpDate}{isDue ? ' (Due)' : ''}
                      </td>
                      <td className={`py-3 px-4 text-xs font-semibold ${statusColor}`}>
                        {lead.status}
                        {lead.convertedStudentId ? ` (#${lead.convertedStudentId})` : ''}
                      </td>
                      <td className="py-3 px-5 text-right">
                        <div className="inline-flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => handleCopyFollowUp(lead)}
                            title="Copy follow-up message"
                            className="p-1.5 text-slate-500 hover:text-navy-900 hover:bg-slate-100 rounded-lg"
                          >
                            <Copy size={14} />
                          </button>
                          {canWrite && lead.status !== 'Converted' && (
                            <button
                              type="button"
                              onClick={() =>
                                confirmAction({
                                  title: 'Convert lead to student?',
                                  message: `Enroll ${lead.name} into ${lead.course} and create their student portal login (std_[ID] / 123)?`,
                                  confirmLabel: 'Convert & Enroll',
                                  onConfirm: () => onConvertLead(lead),
                                })
                              }
                              className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg hover:bg-emerald-100"
                            >
                              <UserCheck size={13} /> Enroll
                            </button>
                          )}
                          {canWrite && (
                            <>
                              <button
                                type="button"
                                onClick={() => openEdit(lead)}
                                className="p-1.5 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                                title="Edit"
                              >
                                <Edit size={14} />
                              </button>
                              <button
                                type="button"
                                onClick={() => handleDelete(lead)}
                                className="p-1.5 text-slate-400 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                                title="Delete"
                              >
                                <Trash2 size={14} />
                              </button>
                            </>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {showModal && (
        <Modal
          title={form.id ? 'Edit Inquiry Lead' : 'Add Admissions Inquiry'}
          onClose={() => setShowModal(false)}
          size="md"
          footer={
            <>
              <button type="button" onClick={() => setShowModal(false)} className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg">
                Cancel
              </button>
              <button type="submit" form="inquiry-form" className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg">
                Save Inquiry
              </button>
            </>
          }
        >
          <form id="inquiry-form" onSubmit={handleSave} className="space-y-4 text-sm">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
                <input type="text" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Phone *</label>
                <input type="tel" required value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm font-mono" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Email</label>
                <input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Interested Course</label>
                <select value={form.course} onChange={(e) => setForm({ ...form, course: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                  {courses.map((c) => <option key={c.id} value={c.name}>{c.name}</option>)}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Lead Source</label>
                <select value={form.source} onChange={(e) => setForm({ ...form, source: e.target.value as InquirySource })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                  {SOURCES.map((s) => <option key={s} value={s}>{s}</option>)}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value as InquiryStatus })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                  {STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Next Follow-up Date *</label>
                <input type="date" required value={form.followUpDate} onChange={(e) => setForm({ ...form, followUpDate: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Assigned Staff</label>
                <input type="text" value={form.assignedTo} onChange={(e) => setForm({ ...form, assignedTo: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Notes</label>
              <textarea rows={3} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} placeholder="Questions asked, preferred batch, discount discussion..." className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm resize-none" />
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
};
