import React, { useMemo, useState } from 'react';
import {
  CheckCircle2,
  Download,
  Edit,
  Plus,
  Printer,
  RefreshCw,
  Trash2,
} from 'lucide-react';
import {
  AcademySettings,
  ConfirmOptions,
  CourseItem,
  LedgerTransaction,
  LogType,
  PaymentMethod,
  PayrollRecord,
  StaffProfile,
  UserAccount,
} from '../types';
import { currentMonthKey, downloadCSV, formatCurrency, hasPerm, todayISO } from '../utils/helpers';
import { EmptyState, Modal, StatCard } from './UI';
import { SalarySlipModal } from './PrintViews';

const PAY_METHODS: PaymentMethod[] = ['Cash', 'Bank Transfer', 'JazzCash', 'EasyPaisa', 'Cheque'];

export const HRPayrollTab: React.FC<{
  staffProfiles: StaffProfile[];
  setStaffProfiles: React.Dispatch<React.SetStateAction<StaffProfile[]>>;
  payrollRecords: PayrollRecord[];
  setPayrollRecords: React.Dispatch<React.SetStateAction<PayrollRecord[]>>;
  transactions: LedgerTransaction[];
  setTransactions: React.Dispatch<React.SetStateAction<LedgerTransaction[]>>;
  courses: CourseItem[];
  settings: AcademySettings;
  currentUser: UserAccount;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  staffProfiles,
  setStaffProfiles,
  payrollRecords,
  setPayrollRecords,
  setTransactions,
  courses,
  settings,
  currentUser,
  logActivity,
  notify,
  confirmAction,
}) => {
  const canWrite = hasPerm(currentUser, 'hrWrite');
  const [subTab, setSubTab] = useState<'payroll' | 'staff'>('payroll');
  const [selectedMonth, setSelectedMonth] = useState(currentMonthKey());

  // Staff modal
  const [showStaffModal, setShowStaffModal] = useState(false);
  const [staffForm, setStaffForm] = useState({
    id: null as number | null,
    name: '',
    designation: 'Instructor',
    department: courses[0]?.name || 'Administration',
    phone: '',
    cnic: '',
    joiningDate: todayISO(),
    monthlySalary: 35000,
    bankDetails: '',
    active: true,
  });

  // Payroll edit modal
  const [editPayroll, setEditPayroll] = useState<PayrollRecord | null>(null);
  const [payForm, setPayForm] = useState({ bonus: 0, deductions: 0, absentDays: 0, note: '' });

  // Pay confirmation modal
  const [payingRecord, setPayingRecord] = useState<PayrollRecord | null>(null);
  const [payMethod, setPayMethod] = useState<PaymentMethod>('Bank Transfer');

  // Slip print modal
  const [slipRecord, setSlipRecord] = useState<PayrollRecord | null>(null);

  const monthRecords = useMemo(
    () => payrollRecords.filter((r) => r.month === selectedMonth).sort((a, b) => a.staffName.localeCompare(b.staffName)),
    [payrollRecords, selectedMonth]
  );

  const stats = useMemo(() => {
    const activeStaff = staffProfiles.filter((s) => s.active).length;
    const totalDue = monthRecords.reduce((s, r) => s + r.netSalary, 0);
    const totalPaid = monthRecords.filter((r) => r.status === 'Paid').reduce((s, r) => s + r.netSalary, 0);
    const pendingCount = monthRecords.filter((r) => r.status === 'Pending').length;
    return { activeStaff, totalDue, totalPaid, pendingCount };
  }, [staffProfiles, monthRecords]);

  const openNewStaff = () => {
    setStaffForm({
      id: null,
      name: '',
      designation: 'Instructor',
      department: courses[0]?.name || 'Administration',
      phone: '',
      cnic: '',
      joiningDate: todayISO(),
      monthlySalary: 35000,
      bankDetails: '',
      active: true,
    });
    setShowStaffModal(true);
  };

  const openEditStaff = (s: StaffProfile) => {
    setStaffForm({
      id: s.id,
      name: s.name,
      designation: s.designation,
      department: s.department,
      phone: s.phone,
      cnic: s.cnic || '',
      joiningDate: s.joiningDate,
      monthlySalary: s.monthlySalary,
      bankDetails: s.bankDetails || '',
      active: s.active,
    });
    setShowStaffModal(true);
  };

  const handleSaveStaff = (e: React.FormEvent) => {
    e.preventDefault();
    if (!staffForm.name.trim()) return;
    if (staffForm.id !== null) {
      setStaffProfiles((prev) =>
        prev.map((s) =>
          s.id === staffForm.id
            ? {
                ...s,
                name: staffForm.name.trim(),
                designation: staffForm.designation.trim(),
                department: staffForm.department.trim(),
                phone: staffForm.phone.trim(),
                cnic: staffForm.cnic.trim(),
                joiningDate: staffForm.joiningDate,
                monthlySalary: Math.max(0, Number(staffForm.monthlySalary) || 0),
                bankDetails: staffForm.bankDetails.trim(),
                active: staffForm.active,
              }
            : s
        )
      );
      logActivity(`Updated staff profile: ${staffForm.name.trim()}`, 'info');
      notify('Staff profile updated.', 'success');
    } else {
      const nextId = staffProfiles.length > 0 ? Math.max(...staffProfiles.map((s) => s.id)) + 1 : 4001;
      setStaffProfiles((prev) => [
        ...prev,
        {
          id: nextId,
          name: staffForm.name.trim(),
          designation: staffForm.designation.trim(),
          department: staffForm.department.trim(),
          phone: staffForm.phone.trim(),
          cnic: staffForm.cnic.trim(),
          joiningDate: staffForm.joiningDate,
          monthlySalary: Math.max(0, Number(staffForm.monthlySalary) || 0),
          bankDetails: staffForm.bankDetails.trim(),
          active: staffForm.active,
        },
      ]);
      logActivity(`Added staff member: ${staffForm.name.trim()} (${staffForm.designation})`, 'success');
      notify('Staff member added.', 'success');
    }
    setShowStaffModal(false);
  };

  const handleDeleteStaff = (s: StaffProfile) => {
    confirmAction({
      title: 'Delete staff profile?',
      message: `Remove ${s.name} from the staff directory? Historical salary slips remain intact.`,
      confirmLabel: 'Delete',
      danger: true,
      onConfirm: () => {
        setStaffProfiles((prev) => prev.filter((item) => item.id !== s.id));
        logActivity(`Deleted staff profile: ${s.name}`, 'warning');
        notify('Staff profile deleted.', 'info');
      },
    });
  };

  const handleGeneratePayroll = () => {
    const activeStaff = staffProfiles.filter((s) => s.active);
    if (activeStaff.length === 0) {
      notify('No active staff members found.', 'warning');
      return;
    }
    const existingIds = new Set(monthRecords.map((r) => r.staffId));
    const toAdd = activeStaff.filter((s) => !existingIds.has(s.id));
    if (toAdd.length === 0) {
      notify(`Payroll for ${selectedMonth} already exists for all active staff.`, 'info');
      return;
    }

    let nextId = payrollRecords.length > 0 ? Math.max(...payrollRecords.map((r) => r.id)) + 1 : 7001;
    const newRecords: PayrollRecord[] = toAdd.map((s) => {
      const id = nextId++;
      return {
        id,
        slipNo: `PAY-${selectedMonth.replace('-', '')}-${String(id).slice(-3)}`,
        staffId: s.id,
        staffName: s.name,
        designation: s.designation,
        month: selectedMonth,
        baseSalary: s.monthlySalary,
        bonus: 0,
        deductions: 0,
        absentDays: 0,
        netSalary: s.monthlySalary,
        status: 'Pending',
      };
    });

    setPayrollRecords((prev) => [...newRecords, ...prev]);
    logActivity(`Generated ${newRecords.length} payroll slips for ${selectedMonth}`, 'success');
    notify(`Generated ${newRecords.length} payroll slip(s) for ${selectedMonth}.`, 'success');
  };

  const openEditPayroll = (rec: PayrollRecord) => {
    setEditPayroll(rec);
    setPayForm({
      bonus: rec.bonus,
      deductions: rec.deductions,
      absentDays: rec.absentDays,
      note: rec.note || '',
    });
  };

  const computeNetSalary = (base: number, bonus: number, deductions: number, absentDays: number) => {
    const absentCut = absentDays > 0 ? Math.round((base / 30) * absentDays) : 0;
    return Math.max(0, base + bonus - deductions - absentCut);
  };

  const handleSavePayrollAdjust = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editPayroll) return;
    const bonus = Math.max(0, Number(payForm.bonus) || 0);
    const deductions = Math.max(0, Number(payForm.deductions) || 0);
    const absentDays = Math.max(0, Math.min(30, Number(payForm.absentDays) || 0));
    const netSalary = computeNetSalary(editPayroll.baseSalary, bonus, deductions, absentDays);

    setPayrollRecords((prev) =>
      prev.map((r) =>
        r.id === editPayroll.id
          ? { ...r, bonus, deductions, absentDays, netSalary, note: payForm.note.trim() }
          : r
      )
    );
    logActivity(`Adjusted salary slip ${editPayroll.slipNo}: ${formatCurrency(netSalary)}`, 'info');
    notify('Salary slip updated.', 'success');
    setEditPayroll(null);
  };

  const handleConfirmMarkPaid = () => {
    if (!payingRecord) return;
    const date = todayISO();
    setPayrollRecords((prev) =>
      prev.map((r) =>
        r.id === payingRecord.id
          ? { ...r, status: 'Paid', paidDate: date, method: payMethod }
          : r
      )
    );
    setTransactions((prev) => [
      {
        id: Date.now() + Math.floor(Math.random() * 1000),
        type: 'expense',
        amount: payingRecord.netSalary,
        category: 'Salaries',
        description: `Salary ${payingRecord.month} — ${payingRecord.staffName} (${payingRecord.slipNo}, ${payMethod})`,
        date,
      },
      ...prev,
    ]);
    logActivity(
      `Disbursed salary ${payingRecord.slipNo} (${formatCurrency(payingRecord.netSalary)}) to ${payingRecord.staffName}`,
      'success'
    );
    notify('Salary marked Paid and recorded in Finances ledger.', 'success');
    setPayingRecord(null);
  };

  const handleExportPayroll = () => {
    downloadCSV(
      `payroll-${selectedMonth}.csv`,
      ['Slip No', 'Staff Name', 'Designation', 'Month', 'Base Salary', 'Bonus', 'Deductions', 'Absent Days', 'Net Salary', 'Status', 'Paid Date', 'Method'],
      monthRecords.map((r) => [
        r.slipNo,
        r.staffName,
        r.designation,
        r.month,
        r.baseSalary,
        r.bonus,
        r.deductions,
        r.absentDays,
        r.netSalary,
        r.status,
        r.paidDate || '',
        r.method || '',
      ])
    );
    notify(`Exported ${monthRecords.length} payroll records.`, 'success');
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">HR & Staff Payroll</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Maintain faculty & staff profiles, generate monthly payroll slips, and auto-post disbursements to Finances.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {subTab === 'payroll' ? (
            <>
              <input
                type="month"
                value={selectedMonth}
                onChange={(e) => setSelectedMonth(e.target.value)}
                className="px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono bg-white"
              />
              <button
                type="button"
                onClick={handleExportPayroll}
                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 whitespace-nowrap"
              >
                <Download size={14} /> CSV
              </button>
              {canWrite && (
                <button
                  type="button"
                  onClick={handleGeneratePayroll}
                  className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap"
                >
                  <RefreshCw size={14} /> Generate Payroll
                </button>
              )}
            </>
          ) : (
            canWrite && (
              <button
                type="button"
                onClick={openNewStaff}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap"
              >
                <Plus size={15} /> Add Staff Member
              </button>
            )
          )}
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <StatCard label="Active Staff" value={String(stats.activeStaff)} detail={`${staffProfiles.length} total profiles`} />
        <StatCard
          label={`Payroll Total (${selectedMonth})`}
          value={formatCurrency(stats.totalDue)}
          detail={`${stats.pendingCount} slip(s) pending payment`}
          tone={stats.pendingCount > 0 ? 'warning' : 'positive'}
        />
        <StatCard
          label={`Paid Out (${selectedMonth})`}
          value={formatCurrency(stats.totalPaid)}
          detail="Synced to expense ledger"
          tone="positive"
        />
      </div>

      <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-lg w-fit">
        <button
          type="button"
          onClick={() => setSubTab('payroll')}
          className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors ${
            subTab === 'payroll' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
          }`}
        >
          Monthly Payroll ({monthRecords.length})
        </button>
        <button
          type="button"
          onClick={() => setSubTab('staff')}
          className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors ${
            subTab === 'staff' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
          }`}
        >
          Staff Directory ({staffProfiles.length})
        </button>
      </div>

      {subTab === 'payroll' ? (
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          {monthRecords.length === 0 ? (
            <EmptyState
              title={`No payroll generated for ${selectedMonth}`}
              description="Click Generate Payroll to automatically create salary slips for all active staff members."
              actionLabel={canWrite ? 'Generate Payroll' : undefined}
              onAction={canWrite ? handleGeneratePayroll : undefined}
            />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm whitespace-nowrap">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-3 px-5 font-semibold">Slip / Staff</th>
                    <th className="py-3 px-4 font-semibold text-right">Base</th>
                    <th className="py-3 px-4 font-semibold text-right">Bonus</th>
                    <th className="py-3 px-4 font-semibold text-right">Deductions</th>
                    <th className="py-3 px-4 font-semibold text-right">Net Pay</th>
                    <th className="py-3 px-4 font-semibold">Status</th>
                    <th className="py-3 px-5 font-semibold text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {monthRecords.map((rec) => (
                    <tr key={rec.id} className="hover:bg-slate-50/70">
                      <td className="py-3 px-5">
                        <div className="font-semibold text-slate-900">{rec.staffName}</div>
                        <div className="text-xs text-slate-500 font-mono">
                          {rec.slipNo} · {rec.designation}
                        </div>
                      </td>
                      <td className="py-3 px-4 text-right font-mono text-xs text-slate-700">{formatCurrency(rec.baseSalary)}</td>
                      <td className="py-3 px-4 text-right font-mono text-xs text-emerald-700">
                        {rec.bonus > 0 ? `+${formatCurrency(rec.bonus)}` : '—'}
                      </td>
                      <td className="py-3 px-4 text-right font-mono text-xs text-rose-700">
                        {rec.deductions > 0 || rec.absentDays > 0
                          ? `-${formatCurrency(rec.deductions + Math.round((rec.baseSalary / 30) * rec.absentDays))}`
                          : '—'}
                        {rec.absentDays > 0 && <span className="block text-[10px] text-slate-400">{rec.absentDays}d absent</span>}
                      </td>
                      <td className="py-3 px-4 text-right font-mono font-bold text-slate-900">{formatCurrency(rec.netSalary)}</td>
                      <td className="py-3 px-4 text-xs">
                        {rec.status === 'Paid' ? (
                          <span className="font-semibold text-emerald-700">Paid · {rec.paidDate}</span>
                        ) : (
                          <span className="font-semibold text-amber-700">Pending</span>
                        )}
                      </td>
                      <td className="py-3 px-5 text-right">
                        <div className="inline-flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => setSlipRecord(rec)}
                            className="p-1.5 text-slate-500 hover:text-navy-900 hover:bg-slate-100 rounded-lg"
                            title="Print Salary Slip"
                          >
                            <Printer size={14} />
                          </button>
                          {canWrite && rec.status === 'Pending' && (
                            <>
                              <button
                                type="button"
                                onClick={() => openEditPayroll(rec)}
                                className="p-1.5 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                                title="Adjust Bonus / Deductions"
                              >
                                <Edit size={14} />
                              </button>
                              <button
                                type="button"
                                onClick={() => {
                                  setPayMethod('Bank Transfer');
                                  setPayingRecord(rec);
                                }}
                                className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg hover:bg-emerald-100"
                              >
                                <CheckCircle2 size={13} /> Mark Paid
                              </button>
                            </>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      ) : (
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          {staffProfiles.length === 0 ? (
            <EmptyState
              title="No staff profiles added"
              description="Add instructors, coordinators, and admin staff to manage monthly payroll."
              actionLabel={canWrite ? 'Add Staff Member' : undefined}
              onAction={canWrite ? openNewStaff : undefined}
            />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm whitespace-nowrap">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-3 px-5 font-semibold">Employee</th>
                    <th className="py-3 px-4 font-semibold">Department</th>
                    <th className="py-3 px-4 font-semibold">Phone</th>
                    <th className="py-3 px-4 font-semibold">Joined</th>
                    <th className="py-3 px-4 font-semibold text-right">Monthly Salary</th>
                    <th className="py-3 px-4 font-semibold">Status</th>
                    {canWrite && <th className="py-3 px-5 font-semibold text-right">Actions</th>}
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {staffProfiles.map((s) => (
                    <tr key={s.id} className="hover:bg-slate-50/70">
                      <td className="py-3 px-5">
                        <div className="font-semibold text-slate-900">{s.name}</div>
                        <div className="text-xs text-slate-500">{s.designation}</div>
                      </td>
                      <td className="py-3 px-4 text-xs text-slate-700">{s.department}</td>
                      <td className="py-3 px-4 text-xs font-mono text-slate-600">{s.phone}</td>
                      <td className="py-3 px-4 text-xs font-mono text-slate-600">{s.joiningDate}</td>
                      <td className="py-3 px-4 text-right font-mono font-bold text-slate-900">
                        {formatCurrency(s.monthlySalary)}
                      </td>
                      <td className="py-3 px-4 text-xs">
                        <span className={`font-semibold ${s.active ? 'text-emerald-700' : 'text-slate-400'}`}>
                          {s.active ? 'Active' : 'Inactive'}
                        </span>
                      </td>
                      {canWrite && (
                        <td className="py-3 px-5 text-right">
                          <div className="inline-flex items-center gap-1">
                            <button
                              type="button"
                              onClick={() => openEditStaff(s)}
                              className="p-1.5 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                              title="Edit"
                            >
                              <Edit size={14} />
                            </button>
                            <button
                              type="button"
                              onClick={() => handleDeleteStaff(s)}
                              className="p-1.5 text-slate-400 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                              title="Delete"
                            >
                              <Trash2 size={14} />
                            </button>
                          </div>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      )}

      {/* Staff Modal */}
      {showStaffModal && (
        <Modal
          title={staffForm.id ? 'Edit Staff Member' : 'Add Staff Member'}
          onClose={() => setShowStaffModal(false)}
          size="md"
          footer={
            <>
              <button
                type="button"
                onClick={() => setShowStaffModal(false)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="staff-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
              >
                Save Staff
              </button>
            </>
          }
        >
          <form id="staff-form" onSubmit={handleSaveStaff} className="space-y-4 text-sm">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
                <input
                  type="text"
                  required
                  value={staffForm.name}
                  onChange={(e) => setStaffForm({ ...staffForm, name: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Designation *</label>
                <input
                  type="text"
                  required
                  value={staffForm.designation}
                  onChange={(e) => setStaffForm({ ...staffForm, designation: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Department / Course</label>
                <input
                  type="text"
                  value={staffForm.department}
                  onChange={(e) => setStaffForm({ ...staffForm, department: e.target.value })}
                  list="dept-options"
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg"
                />
                <datalist id="dept-options">
                  <option value="Administration" />
                  <option value="Accounts" />
                  {courses.map((c) => (
                    <option key={c.id} value={c.name} />
                  ))}
                </datalist>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Phone *</label>
                <input
                  type="tel"
                  required
                  value={staffForm.phone}
                  onChange={(e) => setStaffForm({ ...staffForm, phone: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Monthly Salary (Rs.) *</label>
                <input
                  type="number"
                  min={0}
                  required
                  value={staffForm.monthlySalary}
                  onChange={(e) => setStaffForm({ ...staffForm, monthlySalary: Number(e.target.value) })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Joining Date</label>
                <input
                  type="date"
                  value={staffForm.joiningDate}
                  onChange={(e) => setStaffForm({ ...staffForm, joiningDate: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">CNIC (optional)</label>
                <input
                  type="text"
                  value={staffForm.cnic}
                  onChange={(e) => setStaffForm({ ...staffForm, cnic: e.target.value })}
                  placeholder="11101-XXXXXXX-X"
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Bank / Wallet Details</label>
                <input
                  type="text"
                  value={staffForm.bankDetails}
                  onChange={(e) => setStaffForm({ ...staffForm, bankDetails: e.target.value })}
                  placeholder="Bank name & account no."
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"
                />
              </div>
            </div>
            <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
              <input
                type="checkbox"
                checked={staffForm.active}
                onChange={(e) => setStaffForm({ ...staffForm, active: e.target.checked })}
                className="rounded border-slate-300 text-navy-900"
              />
              Active employee (included in monthly payroll generation)
            </label>
          </form>
        </Modal>
      )}

      {/* Adjust Payroll Modal */}
      {editPayroll && (
        <Modal
          title={`Adjust Payroll: ${editPayroll.staffName}`}
          subtitle={`${editPayroll.slipNo} · Base Salary: ${formatCurrency(editPayroll.baseSalary)}`}
          onClose={() => setEditPayroll(null)}
          size="md"
          footer={
            <>
              <button
                type="button"
                onClick={() => setEditPayroll(null)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="adjust-payroll-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
              >
                Save Adjustment
              </button>
            </>
          }
        >
          <form id="adjust-payroll-form" onSubmit={handleSavePayrollAdjust} className="space-y-4 text-sm">
            <div className="grid grid-cols-3 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Bonus (Rs.)</label>
                <input
                  type="number"
                  min={0}
                  value={payForm.bonus}
                  onChange={(e) => setPayForm({ ...payForm, bonus: Number(e.target.value) })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Deductions (Rs.)</label>
                <input
                  type="number"
                  min={0}
                  value={payForm.deductions}
                  onChange={(e) => setPayForm({ ...payForm, deductions: Number(e.target.value) })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Absent Days</label>
                <input
                  type="number"
                  min={0}
                  max={30}
                  value={payForm.absentDays}
                  onChange={(e) => setPayForm({ ...payForm, absentDays: Number(e.target.value) })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs"
                />
              </div>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Adjustment Note</label>
              <input
                type="text"
                value={payForm.note}
                onChange={(e) => setPayForm({ ...payForm, note: e.target.value })}
                placeholder="Performance bonus, advance recovery, etc."
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"
              />
            </div>
            <div className="p-3 bg-slate-50 border border-slate-200 rounded-lg flex items-center justify-between text-xs tabular-nums">
              <span className="font-semibold text-slate-600">Updated Net Salary</span>
              <span className="font-mono font-bold text-base text-navy-900">
                {formatCurrency(
                  computeNetSalary(
                    editPayroll.baseSalary,
                    Number(payForm.bonus) || 0,
                    Number(payForm.deductions) || 0,
                    Number(payForm.absentDays) || 0
                  )
                )}
              </span>
            </div>
          </form>
        </Modal>
      )}

      {/* Mark Paid Modal */}
      {payingRecord && (
        <Modal
          title="Disburse Salary Payment"
          subtitle={`${payingRecord.staffName} · ${payingRecord.slipNo}`}
          onClose={() => setPayingRecord(null)}
          size="md"
          footer={
            <>
              <button
                type="button"
                onClick={() => setPayingRecord(null)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={handleConfirmMarkPaid}
                className="px-4 py-2 text-xs font-semibold text-white bg-emerald-700 hover:bg-emerald-800 rounded-lg"
              >
                Confirm & Record Expense
              </button>
            </>
          }
        >
          <div className="space-y-4 text-sm">
            <div className="p-4 bg-slate-50 border border-slate-200 rounded-xl flex items-center justify-between">
              <span className="text-slate-600">Net Amount to Pay</span>
              <span className="font-mono text-xl font-bold text-slate-900">{formatCurrency(payingRecord.netSalary)}</span>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Payment Method</label>
              <select
                value={payMethod}
                onChange={(e) => setPayMethod(e.target.value as PaymentMethod)}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white"
              >
                {PAY_METHODS.map((m) => (
                  <option key={m} value={m}>
                    {m}
                  </option>
                ))}
              </select>
            </div>
            <p className="text-xs text-slate-500">
              Confirming will mark this slip as Paid and automatically add a <strong>Salaries</strong> expense transaction to the academy ledger.
            </p>
          </div>
        </Modal>
      )}

      {slipRecord && (
        <SalarySlipModal
          record={slipRecord}
          settings={settings}
          onClose={() => setSlipRecord(null)}
        />
      )}
    </div>
  );
};
