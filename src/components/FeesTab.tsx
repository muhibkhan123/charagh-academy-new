import React, { useMemo, useState } from 'react';
import { CheckCircle2, Copy, DollarSign, FileText, Plus, Printer, Search, Trash2 } from 'lucide-react';
import {
  AcademySettings,
  ConfirmOptions,
  FeeInstallment,
  FeePayment,
  LedgerTransaction,
  LogType,
  PaymentMethod,
  Student,
  UserAccount,
} from '../types';
import {
  copyToClipboard,
  formatCurrency,
  getStudentArrears,
  hasPerm,
  todayISO,
} from '../utils/helpers';
import { EmptyState, Modal, StatCard } from './UI';
import { FeeDemandSlipModal, PaymentReceiptModal } from './PrintViews';

const PAYMENT_METHODS: PaymentMethod[] = ['Cash', 'Bank Transfer', 'JazzCash', 'EasyPaisa', 'Cheque'];

export const FeesTab: React.FC<{
  students: Student[];
  setStudents: React.Dispatch<React.SetStateAction<Student[]>>;
  feePayments: FeePayment[];
  setFeePayments: React.Dispatch<React.SetStateAction<FeePayment[]>>;
  installments: FeeInstallment[];
  setInstallments: React.Dispatch<React.SetStateAction<FeeInstallment[]>>;
  setTransactions: React.Dispatch<React.SetStateAction<LedgerTransaction[]>>;
  currentUser: UserAccount;
  settings: AcademySettings;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  students,
  setStudents,
  feePayments,
  setFeePayments,
  installments,
  setInstallments,
  setTransactions,
  currentUser,
  settings,
  logActivity,
  notify,
  confirmAction,
}) => {
  const canWrite = hasPerm(currentUser, 'feesWrite');
  const isTeacher = currentUser.role === 'teacher';
  const today = todayISO();

  const [subTab, setSubTab] = useState<'all' | 'pending' | 'installments' | 'history'>('all');
  const [searchTerm, setSearchTerm] = useState('');

  const [payStudent, setPayStudent] = useState<Student | null>(null);
  const [payAmount, setPayAmount] = useState('');
  const [payMethod, setPayMethod] = useState<PaymentMethod>('Cash');
  const [payNote, setPayNote] = useState('');
  const [payDate, setPayDate] = useState(todayISO());
  const [payingInstallmentId, setPayingInstallmentId] = useState<number | null>(null);

  const [showInstModal, setShowInstModal] = useState(false);
  const [instForm, setInstForm] = useState({
    studentId: '',
    label: 'Installment #1',
    amount: '',
    dueDate: todayISO(),
  });

  const [activeReceipt, setActiveReceipt] = useState<FeePayment | null>(null);
  const [demandStudent, setDemandStudent] = useState<Student | null>(null);

  const scopedStudents = useMemo(() => {
    const term = searchTerm.trim().toLowerCase();
    return students.filter((s) => {
      if (isTeacher && currentUser.category && s.category !== currentUser.category) return false;
      const matchesSearch =
        !term ||
        s.name.toLowerCase().includes(term) ||
        String(s.id).includes(term) ||
        s.category.toLowerCase().includes(term);
      if (subTab === 'pending') return matchesSearch && getStudentArrears(s) > 0;
      return matchesSearch;
    });
  }, [students, searchTerm, subTab, isTeacher, currentUser]);

  const scopedHistory = useMemo(() => {
    const term = searchTerm.trim().toLowerCase();
    return feePayments.filter((p) => {
      if (isTeacher && currentUser.category && p.course !== currentUser.category) return false;
      return (
        !term ||
        p.studentName.toLowerCase().includes(term) ||
        p.receiptNo.toLowerCase().includes(term) ||
        String(p.studentId).includes(term)
      );
    });
  }, [feePayments, searchTerm, isTeacher, currentUser]);

  const scopedInstallments = useMemo(() => {
    const term = searchTerm.trim().toLowerCase();
    return installments
      .filter((inst) => {
        const st = students.find((s) => s.id === inst.studentId);
        if (isTeacher && currentUser.category && st?.category !== currentUser.category) return false;
        if (!term) return true;
        return (
          inst.label.toLowerCase().includes(term) ||
          (st?.name.toLowerCase().includes(term) ?? false) ||
          String(inst.studentId).includes(term)
        );
      })
      .sort((a, b) => {
        if (a.status !== b.status) return a.status === 'Pending' ? -1 : 1;
        return a.dueDate.localeCompare(b.dueDate);
      });
  }, [installments, students, searchTerm, isTeacher, currentUser]);

  const stats = useMemo(() => {
    const relevant = isTeacher && currentUser.category
      ? students.filter((s) => s.category === currentUser.category)
      : students;
    const collected = relevant.reduce((sum, s) => sum + (Number(s.paid) || 0), 0);
    const arrears = relevant.reduce((sum, s) => sum + getStudentArrears(s), 0);
    const defaulterCount = relevant.filter((s) => getStudentArrears(s) > 0).length;
    const overdueInstallments = scopedInstallments.filter(
      (i) => i.status === 'Pending' && i.dueDate < today
    ).length;
    return { collected, arrears, defaulterCount, overdueInstallments };
  }, [students, isTeacher, currentUser, scopedInstallments, today]);

  const handlePaymentSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!payStudent) return;
    const amount = Number(payAmount);
    const currentArrears = getStudentArrears(payStudent);
    if (!amount || amount <= 0 || amount > currentArrears) {
      notify(`Enter an amount between 1 and ${currentArrears}.`, 'warning');
      return;
    }

    const arrearsAfter = Math.max(0, currentArrears - amount);
    const receiptNo = `REC-${Date.now().toString().slice(-6)}`;

    setStudents((prev) =>
      prev.map((s) => (s.id === payStudent.id ? { ...s, paid: Number(s.paid) + amount } : s))
    );

    const newReceipt: FeePayment = {
      id: Date.now(),
      receiptNo,
      studentId: payStudent.id,
      studentName: payStudent.name,
      course: payStudent.category,
      amount,
      method: payMethod,
      date: payDate,
      timestamp: new Date().toLocaleString(),
      note: payNote.trim(),
      receivedBy: currentUser.name,
      arrearsAfter,
    };

    setFeePayments((prev) => [newReceipt, ...prev]);
    if (payingInstallmentId !== null) {
      setInstallments((prev) =>
        prev.map((i) =>
          i.id === payingInstallmentId
            ? { ...i, status: 'Paid', paidDate: payDate, receiptNo }
            : i
        )
      );
    }
    setTransactions((prev) => [
      {
        id: Date.now() + 1,
        type: 'income',
        amount,
        category: 'Student Fees',
        description: `Fee payment from ${payStudent.name} (Reg: #${payStudent.id}) via ${payMethod}${payNote.trim() ? ` — ${payNote.trim()}` : ''}`,
        date: payDate,
        referenceReceipt: receiptNo,
      },
      ...prev,
    ]);

    logActivity(`Collected ${formatCurrency(amount)} from ${payStudent.name} (${receiptNo})`, 'success');
    notify(`Payment recorded. Receipt ${receiptNo} generated.`, 'success');

    setPayStudent(null);
    setPayingInstallmentId(null);
    setPayAmount('');
    setPayNote('');
    setPayMethod('Cash');
    setActiveReceipt(newReceipt);
  };

  const handleSaveInstallment = (e: React.FormEvent) => {
    e.preventDefault();
    const stId = Number(instForm.studentId);
    const amt = Number(instForm.amount);
    if (!stId || !amt || amt <= 0) {
      notify('Select a student and enter a valid installment amount.', 'warning');
      return;
    }
    const nextId = installments.length > 0 ? Math.max(...installments.map((i) => i.id)) + 1 : 9001;
    setInstallments((prev) => [
      ...prev,
      {
        id: nextId,
        studentId: stId,
        label: instForm.label.trim() || 'Fee Installment',
        amount: amt,
        dueDate: instForm.dueDate,
        status: 'Pending',
      },
    ]);
    logActivity(`Scheduled installment "${instForm.label.trim()}" (${formatCurrency(amt)}) for student #${stId}`, 'info');
    notify('Installment scheduled.', 'success');
    setShowInstModal(false);
    setInstForm({ studentId: '', label: 'Installment #1', amount: '', dueDate: todayISO() });
  };

  const handleDeleteInstallment = (inst: FeeInstallment) => {
    confirmAction({
      title: 'Delete installment?',
      message: `Remove "${inst.label}" (${formatCurrency(inst.amount)}) from the schedule?`,
      confirmLabel: 'Delete',
      danger: true,
      onConfirm: () => {
        setInstallments((prev) => prev.filter((i) => i.id !== inst.id));
        notify('Installment removed.', 'info');
      },
    });
  };

  const handleCopyReminder = async (student: Student) => {
    const due = getStudentArrears(student);
    const text = `Assalam-o-Alaikum ${student.name}, this is a gentle reminder from ${settings.name} that your pending fee balance for ${student.category} (Reg #${student.id}) is ${formatCurrency(due)}. Please visit the accounts office to clear your dues. Thank you.`;
    const ok = await copyToClipboard(text);
    notify(ok ? 'Payment reminder message copied to clipboard.' : 'Could not copy message.', ok ? 'success' : 'error');
  };

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Fee Collection & Receipts</h2>
        <p className="text-sm text-slate-500 mt-0.5">
          Record installment payments, reprint receipts, and send fee due notices.
        </p>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <StatCard label="Total Collected" value={formatCurrency(stats.collected)} tone="positive" />
        <StatCard label="Total Pending Dues" value={formatCurrency(stats.arrears)} tone={stats.arrears > 0 ? 'danger' : 'positive'} />
        <StatCard label="Accounts With Balance" value={String(stats.defaulterCount)} detail="Students with remaining arrears" />
      </div>

      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-lg self-start overflow-x-auto max-w-full">
          <button
            type="button"
            onClick={() => setSubTab('all')}
            className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
              subTab === 'all' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            All Accounts
          </button>
          <button
            type="button"
            onClick={() => setSubTab('pending')}
            className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
              subTab === 'pending' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            Pending Dues ({stats.defaulterCount})
          </button>
          <button
            type="button"
            onClick={() => setSubTab('installments')}
            className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
              subTab === 'installments' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            Installments {stats.overdueInstallments > 0 ? `(${stats.overdueInstallments} overdue)` : `(${scopedInstallments.length})`}
          </button>
          <button
            type="button"
            onClick={() => setSubTab('history')}
            className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
              subTab === 'history' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            Payment History
          </button>
        </div>

        <div className="flex items-center gap-2 w-full sm:w-auto">
          <div className="relative flex-1 sm:w-72">
            <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input
              type="text"
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              placeholder={subTab === 'history' ? 'Search receipt no or student...' : 'Search student or Reg ID...'}
              className="w-full pl-9 pr-3 py-2 border border-slate-300 bg-white rounded-lg text-sm outline-none focus:border-navy-900"
            />
          </div>
          {subTab === 'installments' && canWrite && (
            <button
              type="button"
              onClick={() => setShowInstModal(true)}
              className="inline-flex items-center gap-1 px-3 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap shrink-0"
            >
              <Plus size={14} /> Schedule
            </button>
          )}
        </div>
      </div>

      {subTab === 'installments' ? (
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          {scopedInstallments.length === 0 ? (
            <EmptyState
              title="No installment plans scheduled"
              description="Split pending student fees into dated installments with automatic overdue tracking."
              actionLabel={canWrite ? 'Schedule Installment' : undefined}
              onAction={canWrite ? () => setShowInstModal(true) : undefined}
            />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm whitespace-nowrap">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-3 px-5 font-semibold">Student</th>
                    <th className="py-3 px-4 font-semibold">Installment</th>
                    <th className="py-3 px-4 font-semibold">Due Date</th>
                    <th className="py-3 px-4 font-semibold text-right">Amount</th>
                    <th className="py-3 px-4 font-semibold">Status</th>
                    <th className="py-3 px-5 font-semibold text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {scopedInstallments.map((inst) => {
                    const st = students.find((s) => s.id === inst.studentId);
                    const isOverdue = inst.status === 'Pending' && inst.dueDate < today;
                    return (
                      <tr key={inst.id} className="hover:bg-slate-50/70">
                        <td className="py-3 px-5">
                          <div className="font-semibold text-slate-900">{st?.name || `Student #${inst.studentId}`}</div>
                          <div className="text-xs font-mono text-slate-500">#{inst.studentId} · {st?.category || '—'}</div>
                        </td>
                        <td className="py-3 px-4 text-xs text-slate-700 font-medium">{inst.label}</td>
                        <td className={`py-3 px-4 font-mono text-xs ${isOverdue ? 'font-bold text-rose-700' : 'text-slate-600'}`}>
                          {inst.dueDate}{isOverdue ? ' (Overdue)' : ''}
                        </td>
                        <td className="py-3 px-4 text-right font-mono text-xs font-bold text-slate-900">
                          {formatCurrency(inst.amount)}
                        </td>
                        <td className="py-3 px-4 text-xs">
                          {inst.status === 'Paid' ? (
                            <span className="font-semibold text-emerald-700">Paid · {inst.receiptNo || inst.paidDate}</span>
                          ) : isOverdue ? (
                            <span className="font-semibold text-rose-700">Overdue</span>
                          ) : (
                            <span className="font-semibold text-amber-700">Pending</span>
                          )}
                        </td>
                        <td className="py-3 px-5 text-right">
                          {inst.status === 'Pending' && canWrite ? (
                            <div className="inline-flex items-center gap-1.5">
                              {st && getStudentArrears(st) > 0 && (
                                <button
                                  type="button"
                                  onClick={() => {
                                    setPayingInstallmentId(inst.id);
                                    setPayStudent(st);
                                    setPayAmount(String(Math.min(inst.amount, getStudentArrears(st))));
                                    setPayNote(inst.label);
                                    setPayDate(todayISO());
                                  }}
                                  className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg"
                                >
                                  <CheckCircle2 size={13} /> Pay
                                </button>
                              )}
                              <button
                                type="button"
                                onClick={() => handleDeleteInstallment(inst)}
                                className="p-1.5 text-slate-400 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                                title="Delete"
                              >
                                <Trash2 size={14} />
                              </button>
                            </div>
                          ) : (
                            <span className="text-xs text-slate-400">—</span>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}
        </div>
      ) : subTab !== 'history' ? (
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          {scopedStudents.length === 0 ? (
            <EmptyState
              title={subTab === 'pending' ? 'No pending balances' : 'No accounts found'}
              description={subTab === 'pending' ? 'Every student account is cleared.' : 'Try adjusting your search query.'}
            />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm whitespace-nowrap">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-3 px-5 font-semibold">Student</th>
                    <th className="py-3 px-4 font-semibold">Course</th>
                    <th className="py-3 px-4 font-semibold text-right">Gross Fee</th>
                    <th className="py-3 px-4 font-semibold text-right">Discount</th>
                    <th className="py-3 px-4 font-semibold text-right">Paid</th>
                    <th className="py-3 px-4 font-semibold text-right">Arrears</th>
                    <th className="py-3 px-5 font-semibold text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {scopedStudents.map((s) => {
                    const arrears = getStudentArrears(s);
                    const isClear = arrears <= 0;
                    return (
                      <tr key={s.id} className="hover:bg-slate-50/70 transition-colors">
                        <td className="py-3 px-5">
                          <div className="font-semibold text-slate-900">{s.name}</div>
                          <div className="text-xs font-mono text-slate-500">#{s.id}</div>
                        </td>
                        <td className="py-3 px-4 text-xs text-slate-600">{s.category}</td>
                        <td className="py-3 px-4 text-right font-mono text-xs text-slate-700">{formatCurrency(s.totalFee)}</td>
                        <td className="py-3 px-4 text-right font-mono text-xs text-slate-500">
                          {s.discount > 0 ? `- ${formatCurrency(s.discount)}` : '—'}
                        </td>
                        <td className="py-3 px-4 text-right font-mono text-xs font-semibold text-emerald-700">
                          {formatCurrency(s.paid)}
                        </td>
                        <td className="py-3 px-4 text-right font-mono text-xs">
                          <span className={isClear ? 'text-emerald-700 font-semibold' : 'text-rose-700 font-bold'}>
                            {isClear ? 'Cleared' : formatCurrency(arrears)}
                          </span>
                        </td>
                        <td className="py-3 px-5 text-right">
                          {!isClear ? (
                            <div className="inline-flex items-center gap-1.5">
                              <button
                                type="button"
                                onClick={() => setDemandStudent(s)}
                                title="Print fee due notice"
                                className="p-1.5 text-slate-500 hover:text-navy-900 hover:bg-slate-100 rounded-lg"
                              >
                                <FileText size={15} />
                              </button>
                              <button
                                type="button"
                                onClick={() => handleCopyReminder(s)}
                                title="Copy reminder message"
                                className="p-1.5 text-slate-500 hover:text-navy-900 hover:bg-slate-100 rounded-lg"
                              >
                                <Copy size={15} />
                              </button>
                              {canWrite && (
                                <button
                                  type="button"
                                  onClick={() => {
                                    setPayStudent(s);
                                    setPayAmount(String(arrears));
                                    setPayDate(todayISO());
                                  }}
                                  className="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg"
                                >
                                  <DollarSign size={13} /> Collect
                                </button>
                              )}
                            </div>
                          ) : (
                            <span className="text-xs text-slate-400">Paid in full</span>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}
        </div>
      ) : (
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          {scopedHistory.length === 0 ? (
            <EmptyState
              title="No payment receipts found"
              description="Recorded fee collections and initial admission deposits appear here."
            />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm whitespace-nowrap">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-3 px-5 font-semibold">Receipt</th>
                    <th className="py-3 px-4 font-semibold">Date</th>
                    <th className="py-3 px-4 font-semibold">Student</th>
                    <th className="py-3 px-4 font-semibold">Method</th>
                    <th className="py-3 px-4 font-semibold text-right">Amount</th>
                    <th className="py-3 px-5 font-semibold text-right">Print</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {scopedHistory.map((p) => (
                    <tr key={p.id} className="hover:bg-slate-50/70">
                      <td className="py-3 px-5 font-mono text-xs font-semibold text-navy-900">{p.receiptNo}</td>
                      <td className="py-3 px-4 font-mono text-xs text-slate-500">{p.date}</td>
                      <td className="py-3 px-4">
                        <div className="font-semibold text-slate-900">{p.studentName}</div>
                        <div className="text-xs text-slate-500">#{p.studentId} · {p.course}</div>
                      </td>
                      <td className="py-3 px-4 text-xs text-slate-600">{p.method}</td>
                      <td className="py-3 px-4 text-right font-mono text-xs font-bold text-emerald-700">
                        {formatCurrency(p.amount)}
                      </td>
                      <td className="py-3 px-5 text-right">
                        <button
                          type="button"
                          onClick={() => setActiveReceipt(p)}
                          className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
                        >
                          <Printer size={13} /> Receipt
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      )}

      {/* Collect Payment Modal */}
      {payStudent && (
        <Modal
          title="Record Fee Payment"
          subtitle={`${payStudent.name} · Reg #${payStudent.id}`}
          onClose={() => setPayStudent(null)}
          size="sm"
          footer={
            <>
              <button
                type="button"
                onClick={() => setPayStudent(null)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="fee-pay-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-emerald-600 rounded-lg hover:bg-emerald-700"
              >
                Save & Print Receipt
              </button>
            </>
          }
        >
          <form id="fee-pay-form" onSubmit={handlePaymentSubmit} className="space-y-4 text-sm">
            <div className="bg-slate-50 border border-slate-200 rounded-lg px-4 py-3 flex items-center justify-between tabular-nums">
              <span className="text-xs text-slate-600">Outstanding Balance</span>
              <span className="font-mono font-bold text-rose-700">{formatCurrency(getStudentArrears(payStudent))}</span>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Amount Received (Rs.) *</label>
              <input
                type="number"
                required
                min="1"
                max={getStudentArrears(payStudent)}
                value={payAmount}
                onChange={(e) => setPayAmount(e.target.value)}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm outline-none focus:border-navy-900"
              />
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Method</label>
                <select
                  value={payMethod}
                  onChange={(e) => setPayMethod(e.target.value as PaymentMethod)}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white outline-none focus:border-navy-900"
                >
                  {PAYMENT_METHODS.map((m) => (
                    <option key={m} value={m}>{m}</option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Date</label>
                <input
                  type="date"
                  required
                  value={payDate}
                  onChange={(e) => setPayDate(e.target.value)}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono outline-none focus:border-navy-900"
                />
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Reference / Note</label>
              <input
                type="text"
                value={payNote}
                onChange={(e) => setPayNote(e.target.value)}
                placeholder="e.g. Second installment or TXN ID"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs outline-none focus:border-navy-900"
              />
            </div>
          </form>
        </Modal>
      )}

      {activeReceipt && (
        <PaymentReceiptModal
          receipt={activeReceipt}
          settings={settings}
          onClose={() => setActiveReceipt(null)}
        />
      )}

      {demandStudent && (
        <FeeDemandSlipModal
          student={demandStudent}
          settings={settings}
          onClose={() => setDemandStudent(null)}
        />
      )}

      {/* Schedule Installment Modal */}
      {showInstModal && (
        <Modal
          title="Schedule Fee Installment"
          onClose={() => setShowInstModal(false)}
          size="sm"
          footer={
            <>
              <button
                type="button"
                onClick={() => setShowInstModal(false)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="inst-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
              >
                Save Installment
              </button>
            </>
          }
        >
          <form id="inst-form" onSubmit={handleSaveInstallment} className="space-y-4 text-sm">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Student *</label>
              <select
                required
                value={instForm.studentId}
                onChange={(e) => {
                  const st = students.find((s) => s.id === Number(e.target.value));
                  setInstForm((prev) => ({
                    ...prev,
                    studentId: e.target.value,
                    amount: st ? String(Math.min(getStudentArrears(st), Math.ceil(getStudentArrears(st) / 2))) : prev.amount,
                  }));
                }}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs"
              >
                <option value="">Select student with balance...</option>
                {students
                  .filter((s) => getStudentArrears(s) > 0)
                  .map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.name} (#{s.id}) — Due {formatCurrency(getStudentArrears(s))}
                    </option>
                  ))}
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Installment Label *</label>
              <input
                type="text"
                required
                value={instForm.label}
                onChange={(e) => setInstForm({ ...instForm, label: e.target.value })}
                placeholder="e.g. Second Installment (Month 2)"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"
              />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Amount (Rs.) *</label>
                <input
                  type="number"
                  required
                  min={1}
                  value={instForm.amount}
                  onChange={(e) => setInstForm({ ...instForm, amount: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Due Date *</label>
                <input
                  type="date"
                  required
                  value={instForm.dueDate}
                  onChange={(e) => setInstForm({ ...instForm, dueDate: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs"
                />
              </div>
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
};
