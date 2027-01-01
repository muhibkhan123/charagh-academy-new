import React, { useMemo, useRef, useState } from 'react';
import {
  CreditCard,
  Edit,
  Eye,
  KeyRound,
  Plus,
  Search,
  Trash2,
  Upload,
} from 'lucide-react';
import {
  AcademySettings,
  AttendanceRecord,
  ConfirmOptions,
  CourseItem,
  FeePayment,
  LedgerTransaction,
  LogType,
  Student,
  StudentBatch,
  StudentStatus,
  UserAccount,
} from '../types';
import {
  formatCurrency,
  getStudentArrears,
  getStudentNetFee,
  hasPerm,
  parseStudentCsv,
  todayISO,
} from '../utils/helpers';
import { EmptyState, Modal } from './UI';
import { StudentIdCardModal } from './PrintViews';

const DURATIONS = ['1 Month', '2 Months', '3 Months', '6 Months', '1 Year'];
const BATCHES: StudentBatch[] = ['Morning', 'Afternoon', 'Evening', 'Weekend'];
const STATUSES: StudentStatus[] = ['Active', 'Completed', 'Suspended', 'Dropped'];

interface StudentFormState {
  id: number | null;
  name: string;
  fname: string;
  phone: string;
  guardianPhone: string;
  cnic: string;
  address: string;
  gender: Student['gender'];
  category: string;
  duration: string;
  batch: StudentBatch;
  totalFee: string;
  discount: string;
  paid: string;
  status: StudentStatus;
  photo: string;
  notes: string;
}

export const StudentsTab: React.FC<{
  students: Student[];
  setStudents: React.Dispatch<React.SetStateAction<Student[]>>;
  users: UserAccount[];
  setUsers: React.Dispatch<React.SetStateAction<UserAccount[]>>;
  courses: CourseItem[];
  feePayments: FeePayment[];
  setFeePayments: React.Dispatch<React.SetStateAction<FeePayment[]>>;
  setTransactions: React.Dispatch<React.SetStateAction<LedgerTransaction[]>>;
  attendance: AttendanceRecord[];
  currentUser: UserAccount;
  settings: AcademySettings;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  students,
  setStudents,
  users,
  setUsers,
  courses,
  feePayments,
  setFeePayments,
  setTransactions,
  attendance,
  currentUser,
  settings,
  logActivity,
  notify,
  confirmAction,
}) => {
  const canWrite = hasPerm(currentUser, 'studentsWrite');
  const canDelete = hasPerm(currentUser, 'studentsDelete');
  const isTeacher = currentUser.role === 'teacher';

  const [searchTerm, setSearchTerm] = useState('');
  const [filterCat, setFilterCat] = useState('All');
  const [filterStatus, setFilterStatus] = useState('All');
  const [filterFee, setFilterFee] = useState<'All' | 'Cleared' | 'Pending'>('All');

  const [showFormModal, setShowFormModal] = useState(false);
  const [viewStudent, setViewStudent] = useState<Student | null>(null);
  const [idCardStudent, setIdCardStudent] = useState<Student | null>(null);
  const csvInputRef = useRef<HTMLInputElement>(null);

  const defaultCourse = isTeacher && currentUser.category
    ? currentUser.category
    : courses[0]?.name || 'General Subject / Other';

  const getCourseDefaults = (name: string) => {
    const matched = courses.find((c) => c.name === name);
    return {
      fee: matched ? String(matched.defaultFee) : '15000',
      duration: matched?.duration || '3 Months',
    };
  };

  const makeBlankForm = (): StudentFormState => {
    const defs = getCourseDefaults(defaultCourse);
    return {
      id: null,
      name: '',
      fname: '',
      phone: '',
      guardianPhone: '',
      cnic: '',
      address: '',
      gender: 'Male',
      category: defaultCourse,
      duration: defs.duration,
      batch: 'Morning',
      totalFee: defs.fee,
      discount: '0',
      paid: '0',
      status: 'Active',
      photo: '',
      notes: '',
    };
  };

  const [formData, setFormData] = useState<StudentFormState>(makeBlankForm);

  const filteredStudents = useMemo(() => {
    const term = searchTerm.trim().toLowerCase();
    return students.filter((s) => {
      if (isTeacher && currentUser.category && s.category !== currentUser.category) return false;
      const matchesSearch =
        !term ||
        s.name.toLowerCase().includes(term) ||
        s.fname.toLowerCase().includes(term) ||
        String(s.id).includes(term) ||
        s.phone.toLowerCase().includes(term);
      const matchesCat = filterCat === 'All' || s.category === filterCat;
      const matchesStatus = filterStatus === 'All' || s.status === filterStatus;
      const arrears = getStudentArrears(s);
      const matchesFee =
        filterFee === 'All' || (filterFee === 'Cleared' ? arrears <= 0 : arrears > 0);
      return matchesSearch && matchesCat && matchesStatus && matchesFee;
    });
  }, [students, searchTerm, filterCat, filterStatus, filterFee, isTeacher, currentUser]);

  const openNew = () => {
    setFormData(makeBlankForm());
    setShowFormModal(true);
  };

  const openEdit = (s: Student) => {
    setFormData({
      id: s.id,
      name: s.name,
      fname: s.fname,
      phone: s.phone,
      guardianPhone: s.guardianPhone || '',
      cnic: s.cnic || '',
      address: s.address || '',
      gender: s.gender,
      category: s.category,
      duration: s.duration,
      batch: s.batch || 'Morning',
      totalFee: String(s.totalFee),
      discount: String(s.discount),
      paid: String(s.paid),
      status: s.status,
      photo: s.photo || '',
      notes: s.notes || '',
    });
    setShowFormModal(true);
  };

  const handlePhotoUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (file.size > 1.5 * 1024 * 1024) {
      notify('Please choose an image smaller than 1.5 MB.', 'warning');
      return;
    }
    const reader = new FileReader();
    reader.onload = () => {
      if (typeof reader.result === 'string') {
        setFormData((prev) => ({ ...prev, photo: reader.result as string }));
      }
    };
    reader.readAsDataURL(file);
    e.target.value = '';
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    const totalFee = Math.max(0, Number(formData.totalFee) || 0);
    const discount = Math.max(0, Number(formData.discount) || 0);
    const paid = Math.max(0, Number(formData.paid) || 0);

    if (formData.id !== null) {
      setStudents((prev) =>
        prev.map((s) =>
          s.id === formData.id
            ? {
                ...s,
                name: formData.name.trim(),
                fname: formData.fname.trim(),
                phone: formData.phone.trim(),
                guardianPhone: formData.guardianPhone.trim(),
                cnic: formData.cnic.trim(),
                address: formData.address.trim(),
                gender: formData.gender,
                category: formData.category,
                duration: formData.duration,
                batch: formData.batch,
                totalFee,
                discount,
                paid,
                status: formData.status,
                photo: formData.photo,
                notes: formData.notes.trim(),
              }
            : s
        )
      );
      setUsers((prev) =>
        prev.map((u) =>
          u.studentId === formData.id
            ? { ...u, name: formData.name.trim(), phone: formData.phone.trim() }
            : u
        )
      );
      logActivity(`Updated student profile: ${formData.name.trim()} (#${formData.id})`, 'info');
      notify('Student record updated.', 'success');
    } else {
      const newId = students.length > 0 ? Math.max(...students.map((s) => s.id)) + 1 : 1001;
      const enrollDate = todayISO();
      const newStudent: Student = {
        id: newId,
        name: formData.name.trim(),
        fname: formData.fname.trim(),
        phone: formData.phone.trim(),
        guardianPhone: formData.guardianPhone.trim(),
        cnic: formData.cnic.trim(),
        address: formData.address.trim(),
        gender: formData.gender,
        category: formData.category,
        duration: formData.duration,
        batch: formData.batch,
        totalFee,
        discount,
        paid,
        enrollDate,
        status: formData.status,
        photo: formData.photo,
        notes: formData.notes.trim(),
      };
      setStudents((prev) => [...prev, newStudent]);

      const newUsername = `std_${newId}`;
      setUsers((prev) => [
        ...prev,
        {
          id: Date.now(),
          username: newUsername,
          password: '123',
          role: 'student',
          name: newStudent.name,
          phone: newStudent.phone,
          studentId: newId,
          active: true,
        },
      ]);

      // Automatically record initial admission deposit in receipts & income ledger
      if (paid > 0) {
        const receiptNo = `REC-${newId}01`;
        const arrearsAfter = Math.max(0, totalFee - discount - paid);
        const payment: FeePayment = {
          id: Date.now() + 1,
          receiptNo,
          studentId: newId,
          studentName: newStudent.name,
          course: newStudent.category,
          amount: paid,
          method: 'Cash',
          date: enrollDate,
          timestamp: new Date().toLocaleString(),
          note: 'Initial admission deposit',
          receivedBy: currentUser.name,
          arrearsAfter,
        };
        setFeePayments((prev) => [payment, ...prev]);
        setTransactions((prev) => [
          {
            id: Date.now() + 2,
            type: 'income',
            amount: paid,
            category: 'Student Fees',
            description: `Admission deposit from ${newStudent.name} (Reg: #${newId})`,
            date: enrollDate,
            referenceReceipt: receiptNo,
          },
          ...prev,
        ]);
      }

      logActivity(
        `Enrolled student ${newStudent.name} (#${newId}). Portal account: ${newUsername}`,
        'success'
      );
      notify(`Enrolled ${newStudent.name}. Login: ${newUsername} / 123`, 'success');
    }

    setShowFormModal(false);
  };

  const handleDelete = (student: Student) => {
    confirmAction({
      title: 'Delete student record?',
      message: `This permanently removes ${student.name} (#${student.id}) and revokes their portal login account. This cannot be undone.`,
      confirmLabel: 'Delete Student',
      danger: true,
      onConfirm: () => {
        setStudents((prev) => prev.filter((s) => s.id !== student.id));
        setUsers((prev) => prev.filter((u) => u.studentId !== student.id));
        logActivity(`Deleted student record: ${student.name} (#${student.id})`, 'error');
        notify(`Deleted ${student.name}.`, 'info');
      },
    });
  };

  const handleResetStudentPassword = (student: Student) => {
    confirmAction({
      title: 'Reset student password?',
      message: `Reset portal password for ${student.name} (std_${student.id}) back to "123"?`,
      confirmLabel: 'Reset Password',
      onConfirm: () => {
        setUsers((prev) =>
          prev.map((u) => (u.studentId === student.id ? { ...u, password: '123' } : u))
        );
        logActivity(`Reset portal password for student #${student.id}`, 'warning');
        notify(`Password for std_${student.id} reset to 123.`, 'success');
      },
    });
  };

  const handleBulkCsvImport = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
      const text = typeof reader.result === 'string' ? reader.result : '';
      let nextId = students.length > 0 ? Math.max(...students.map((s) => s.id)) + 1 : 1001;
      const parsed = parseStudentCsv(text, defaultCourse, nextId);
      if (parsed.length === 0) {
        notify('No valid rows found in CSV. Ensure a "Student Name" header column exists.', 'error');
        return;
      }

      const addedStudents: Student[] = [];
      const addedUsers: UserAccount[] = [];
      parsed.forEach((row, idx) => {
        const id = nextId++;
        addedStudents.push({ ...row, id });
        addedUsers.push({
          id: Date.now() + idx,
          username: `std_${id}`,
          password: '123',
          role: 'student',
          name: row.name,
          phone: row.phone,
          studentId: id,
          active: true,
        });
      });

      setStudents((prev) => [...prev, ...addedStudents]);
      setUsers((prev) => [...prev, ...addedUsers]);
      logActivity(`Bulk imported ${addedStudents.length} students via CSV.`, 'success');
      notify(`Imported ${addedStudents.length} students with auto-generated logins.`, 'success');
    };
    reader.readAsText(file);
    e.target.value = '';
  };

  const getAttendanceSummary = (studentId: number) => {
    const recs = attendance.filter((a) => a.studentId === studentId);
    if (recs.length === 0) return { total: 0, present: 0, pct: null as number | null };
    const present = recs.filter((a) => a.status === 'Present' || a.status === 'Late').length;
    return { total: recs.length, present, pct: (present / recs.length) * 100 };
  };

  const calculatedArrears = Math.max(
    0,
    (Number(formData.totalFee) || 0) - (Number(formData.discount) || 0) - (Number(formData.paid) || 0)
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 no-print">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Student Directory</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            {filteredStudents.length} student{filteredStudents.length === 1 ? '' : 's'} shown · Manage enrollments, profiles, and ID cards.
          </p>
        </div>
        {canWrite && (
          <div className="flex items-center gap-2 shrink-0">
            <input
              ref={csvInputRef}
              type="file"
              accept=".csv,text/csv"
              className="hidden"
              onChange={handleBulkCsvImport}
            />
            <button
              type="button"
              onClick={() => csvInputRef.current?.click()}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 whitespace-nowrap shrink-0"
            >
              <Upload size={14} /> Import CSV
            </button>
            <button
              type="button"
              onClick={openNew}
              className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap shrink-0"
            >
              <Plus size={15} /> New Enrollment
            </button>
          </div>
        )}
      </div>

      {/* Filters */}
      <div className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col lg:flex-row gap-3 no-print">
        <div className="relative flex-1">
          <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input
            type="text"
            placeholder="Search by name, father name, phone, or Reg ID..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            className="w-full pl-9 pr-3 py-2 border border-slate-300 rounded-lg text-sm bg-slate-50/70 outline-none focus:bg-white focus:ring-2 focus:ring-navy-800/20 focus:border-navy-900"
          />
        </div>
        {!isTeacher && (
          <select
            value={filterCat}
            onChange={(e) => setFilterCat(e.target.value)}
            className="px-3 py-2 border border-slate-300 rounded-lg text-sm bg-slate-50/70 outline-none focus:border-navy-900"
          >
            <option value="All">All Courses</option>
            {courses.map((c) => (
              <option key={c.id} value={c.name}>{c.name}</option>
            ))}
          </select>
        )}
        <select
          value={filterStatus}
          onChange={(e) => setFilterStatus(e.target.value)}
          className="px-3 py-2 border border-slate-300 rounded-lg text-sm bg-slate-50/70 outline-none focus:border-navy-900"
        >
          <option value="All">All Statuses</option>
          {STATUSES.map((st) => (
            <option key={st} value={st}>{st}</option>
          ))}
        </select>
        <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-lg shrink-0">
          {(['All', 'Cleared', 'Pending'] as const).map((feeOpt) => (
            <button
              key={feeOpt}
              type="button"
              onClick={() => setFilterFee(feeOpt)}
              className={`px-3 py-1 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
                filterFee === feeOpt ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              {feeOpt === 'Pending' ? 'Due' : feeOpt}
            </button>
          ))}
        </div>
      </div>

      {/* Table */}
      <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
        {filteredStudents.length === 0 ? (
          <EmptyState
            title="No matching students"
            description="Try clearing your search or filters, or enroll a new student."
            actionLabel={canWrite ? 'New Enrollment' : undefined}
            onAction={canWrite ? openNew : undefined}
          />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                <tr>
                  <th className="py-3 px-5 font-semibold">Reg ID</th>
                  <th className="py-3 px-4 font-semibold">Student</th>
                  <th className="py-3 px-4 font-semibold">Course & Batch</th>
                  <th className="py-3 px-4 font-semibold">Status</th>
                  <th className="py-3 px-4 font-semibold text-right">Fee Balance</th>
                  <th className="py-3 px-5 font-semibold text-right no-print">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 tabular-nums">
                {filteredStudents.map((s) => {
                  const arrears = getStudentArrears(s);
                  const statusTone =
                    s.status === 'Active'
                      ? 'text-emerald-700'
                      : s.status === 'Completed'
                        ? 'text-navy-700'
                        : 'text-rose-700';
                  return (
                    <tr key={s.id} className="hover:bg-slate-50/70 transition-colors">
                      <td className="py-3 px-5 font-mono text-xs text-slate-500">#{s.id}</td>
                      <td className="py-3 px-4">
                        <div className="flex items-center gap-3">
                          {s.photo ? (
                            <img src={s.photo} alt={s.name} className="h-8 w-8 rounded-full object-cover border border-slate-200 shrink-0" />
                          ) : (
                            <div className="h-8 w-8 rounded-full bg-slate-100 text-navy-900 font-bold text-xs flex items-center justify-center shrink-0">
                              {s.name.charAt(0).toUpperCase()}
                            </div>
                          )}
                          <div>
                            <div className="font-semibold text-slate-900">{s.name}</div>
                            <div className="text-xs text-slate-500">S/D of {s.fname} · {s.phone || 'No phone'}</div>
                          </div>
                        </div>
                      </td>
                      <td className="py-3 px-4">
                        <div className="text-slate-800 font-medium">{s.category}</div>
                        <div className="text-xs text-slate-500">{s.duration} · {s.batch || 'Morning'}</div>
                      </td>
                      <td className="py-3 px-4">
                        <span className={`text-xs font-semibold ${statusTone}`}>{s.status}</span>
                      </td>
                      <td className="py-3 px-4 text-right font-mono text-xs">
                        {arrears <= 0 ? (
                          <span className="font-semibold text-emerald-700">Cleared</span>
                        ) : (
                          <span className="font-bold text-rose-700">{formatCurrency(arrears)} due</span>
                        )}
                      </td>
                      <td className="py-3 px-5 text-right no-print">
                        <div className="inline-flex items-center gap-1">
                          <button
                            type="button"
                            onClick={() => setViewStudent(s)}
                            className="p-1.5 rounded-lg text-slate-500 hover:text-navy-900 hover:bg-slate-100"
                            title="View profile"
                          >
                            <Eye size={16} />
                          </button>
                          <button
                            type="button"
                            onClick={() => setIdCardStudent(s)}
                            className="p-1.5 rounded-lg text-slate-500 hover:text-navy-900 hover:bg-slate-100"
                            title="Print ID card"
                          >
                            <CreditCard size={16} />
                          </button>
                          {canWrite && (
                            <button
                              type="button"
                              onClick={() => openEdit(s)}
                              className="p-1.5 rounded-lg text-slate-500 hover:text-amber-700 hover:bg-amber-50"
                              title="Edit record"
                            >
                              <Edit size={16} />
                            </button>
                          )}
                          {canDelete && (
                            <button
                              type="button"
                              onClick={() => handleDelete(s)}
                              className="p-1.5 rounded-lg text-slate-500 hover:text-rose-700 hover:bg-rose-50"
                              title="Delete record"
                            >
                              <Trash2 size={16} />
                            </button>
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

      {/* View Profile Modal */}
      {viewStudent && (
        <Modal
          title={viewStudent.name}
          subtitle={`Reg ID #${viewStudent.id} · Enrolled ${viewStudent.enrollDate}`}
          onClose={() => setViewStudent(null)}
          size="lg"
          footer={
            <>
              <button
                type="button"
                onClick={() => {
                  const target = viewStudent;
                  setViewStudent(null);
                  setIdCardStudent(target);
                }}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
              >
                <CreditCard size={14} /> ID Card
              </button>
              {currentUser.role === 'super_admin' && (
                <button
                  type="button"
                  onClick={() => handleResetStudentPassword(viewStudent)}
                  className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg hover:bg-amber-100"
                >
                  <KeyRound size={14} /> Reset Password
                </button>
              )}
              <button
                type="button"
                onClick={() => setViewStudent(null)}
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
              >
                Close
              </button>
            </>
          }
        >
          <div className="space-y-5 text-sm">
            <div className="flex items-center gap-4 pb-4 border-b border-slate-100">
              {viewStudent.photo ? (
                <img src={viewStudent.photo} alt={viewStudent.name} className="h-16 w-16 rounded-full object-cover border border-slate-200" />
              ) : (
                <div className="h-16 w-16 rounded-full bg-slate-100 text-navy-900 font-bold text-xl flex items-center justify-center">
                  {viewStudent.name.charAt(0).toUpperCase()}
                </div>
              )}
              <div>
                <p className="font-semibold text-slate-900">{viewStudent.category}</p>
                <p className="text-xs text-slate-500 mt-0.5">
                  {viewStudent.duration} · {viewStudent.batch || 'Morning'} · Status: {viewStudent.status}
                </p>
                <p className="text-xs text-slate-500 font-mono mt-1">
                  Portal Login: <strong className="text-slate-800">std_{viewStudent.id}</strong>
                </p>
              </div>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-3 gap-y-4 gap-x-4 text-xs pb-4 border-b border-slate-100">
              <div><span className="text-slate-500 block">Father Name</span><span className="font-semibold text-slate-900">{viewStudent.fname}</span></div>
              <div><span className="text-slate-500 block">Gender</span><span className="font-semibold text-slate-900">{viewStudent.gender}</span></div>
              <div><span className="text-slate-500 block">Mobile</span><span className="font-mono text-slate-900">{viewStudent.phone || '—'}</span></div>
              <div><span className="text-slate-500 block">Guardian Phone</span><span className="font-mono text-slate-900">{viewStudent.guardianPhone || '—'}</span></div>
              <div><span className="text-slate-500 block">CNIC / B-Form</span><span className="font-mono text-slate-900">{viewStudent.cnic || '—'}</span></div>
              <div><span className="text-slate-500 block">Address</span><span className="text-slate-900">{viewStudent.address || '—'}</span></div>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs tabular-nums">
              <div className="bg-slate-50 p-3 rounded-lg">
                <span className="text-slate-500 block">Net Fee</span>
                <span className="font-mono font-bold text-slate-900">{formatCurrency(getStudentNetFee(viewStudent))}</span>
              </div>
              <div className="bg-slate-50 p-3 rounded-lg">
                <span className="text-slate-500 block">Paid</span>
                <span className="font-mono font-bold text-emerald-700">{formatCurrency(viewStudent.paid)}</span>
              </div>
              <div className="bg-slate-50 p-3 rounded-lg">
                <span className="text-slate-500 block">Balance</span>
                <span className="font-mono font-bold text-rose-700">{formatCurrency(getStudentArrears(viewStudent))}</span>
              </div>
              <div className="bg-slate-50 p-3 rounded-lg">
                <span className="text-slate-500 block">Attendance</span>
                {(() => {
                  const att = getAttendanceSummary(viewStudent.id);
                  return (
                    <span className={`font-mono font-bold ${att.pct !== null && att.pct < 75 ? 'text-rose-700' : 'text-slate-900'}`}>
                      {att.pct === null ? 'No records' : `${att.pct.toFixed(0)}% (${att.present}/${att.total})`}
                    </span>
                  );
                })()}
              </div>
            </div>

            <div>
              <h4 className="text-xs font-semibold text-slate-700 mb-2">Payment History</h4>
              {feePayments.filter((p) => p.studentId === viewStudent.id).length === 0 ? (
                <p className="text-xs text-slate-500">No recorded payment receipts yet.</p>
              ) : (
                <div className="border border-slate-200 rounded-lg divide-y divide-slate-100 text-xs tabular-nums">
                  {feePayments
                    .filter((p) => p.studentId === viewStudent.id)
                    .map((p) => (
                      <div key={p.id} className="px-3 py-2 flex items-center justify-between gap-2">
                        <span className="font-mono text-slate-600">{p.receiptNo} · {p.date}</span>
                        <span className="text-slate-500">{p.method}</span>
                        <span className="font-mono font-semibold text-emerald-700">{formatCurrency(p.amount)}</span>
                      </div>
                    ))}
                </div>
              )}
            </div>

            {viewStudent.notes && (
              <div className="text-xs text-slate-600 bg-slate-50 p-3 rounded-lg">
                <strong className="text-slate-800 block mb-0.5">Notes</strong>
                {viewStudent.notes}
              </div>
            )}
          </div>
        </Modal>
      )}

      {/* ID Card Modal */}
      {idCardStudent && (
        <StudentIdCardModal
          student={idCardStudent}
          settings={settings}
          onClose={() => setIdCardStudent(null)}
        />
      )}

      {/* Add/Edit Student Form Modal */}
      {showFormModal && (
        <Modal
          title={formData.id ? `Edit Student #${formData.id}` : 'New Student Enrollment'}
          subtitle={
            formData.id
              ? 'Update profile, course registration, and fee details.'
              : 'Auto-creates student portal login (std_[ID] / password: 123) and logs initial deposit.'
          }
          onClose={() => setShowFormModal(false)}
          size="xl"
          footer={
            <>
              <button
                type="button"
                onClick={() => setShowFormModal(false)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="student-form"
                className="px-5 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
              >
                {formData.id ? 'Save Changes' : 'Enroll Student'}
              </button>
            </>
          }
        >
          <form id="student-form" onSubmit={handleSave} className="space-y-5 text-sm">
            {/* Photo */}
            <div className="flex items-center gap-4 pb-4 border-b border-slate-100">
              {formData.photo ? (
                <img src={formData.photo} alt="Student preview" className="h-14 w-14 rounded-full object-cover border border-slate-200" />
              ) : (
                <div className="h-14 w-14 rounded-full bg-slate-100 text-slate-500 font-bold text-lg flex items-center justify-center">
                  {formData.name ? formData.name.charAt(0).toUpperCase() : '?'}
                </div>
              )}
              <div className="flex items-center gap-2">
                <label className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 cursor-pointer">
                  Upload Photo
                  <input type="file" accept="image/png,image/jpeg,image/webp" className="hidden" onChange={handlePhotoUpload} />
                </label>
                {formData.photo && (
                  <button
                    type="button"
                    onClick={() => setFormData((p) => ({ ...p, photo: '' }))}
                    className="text-xs text-rose-600 font-medium hover:underline"
                  >
                    Remove
                  </button>
                )}
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
                <input
                  type="text"
                  required
                  value={formData.name}
                  onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-none focus:border-navy-900"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Father Name *</label>
                <input
                  type="text"
                  required
                  value={formData.fname}
                  onChange={(e) => setFormData({ ...formData, fname: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-none focus:border-navy-900"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Mobile Phone *</label>
                <input
                  type="tel"
                  required
                  value={formData.phone}
                  onChange={(e) => setFormData({ ...formData, phone: e.target.value })}
                  placeholder="+92 300 0000000"
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-none focus:border-navy-900"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Guardian Phone</label>
                <input
                  type="tel"
                  value={formData.guardianPhone}
                  onChange={(e) => setFormData({ ...formData, guardianPhone: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-none focus:border-navy-900"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">CNIC / B-Form</label>
                <input
                  type="text"
                  value={formData.cnic}
                  onChange={(e) => setFormData({ ...formData, cnic: e.target.value })}
                  placeholder="11101-0000000-0"
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm font-mono outline-none focus:border-navy-900"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Gender</label>
                <select
                  value={formData.gender}
                  onChange={(e) => setFormData({ ...formData, gender: e.target.value as Student['gender'] })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white outline-none focus:border-navy-900"
                >
                  <option value="Male">Male</option>
                  <option value="Female">Female</option>
                  <option value="Other">Other</option>
                </select>
              </div>
              <div className="sm:col-span-2">
                <label className="block text-xs font-semibold text-slate-700 mb-1">Address</label>
                <input
                  type="text"
                  value={formData.address}
                  onChange={(e) => setFormData({ ...formData, address: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-none focus:border-navy-900"
                />
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-4 gap-4 pt-3 border-t border-slate-100">
              <div className="sm:col-span-2">
                <label className="block text-xs font-semibold text-slate-700 mb-1">Course *</label>
                <select
                  disabled={isTeacher}
                  value={formData.category}
                  onChange={(e) => {
                    const nextCat = e.target.value;
                    const defs = getCourseDefaults(nextCat);
                    setFormData((prev) => ({
                      ...prev,
                      category: nextCat,
                      ...(prev.id === null ? { totalFee: defs.fee, duration: defs.duration } : {}),
                    }));
                  }}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white disabled:bg-slate-100 outline-none focus:border-navy-900"
                >
                  {courses.map((c) => (
                    <option key={c.id} value={c.name}>{c.name}</option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Duration</label>
                <select
                  value={formData.duration}
                  onChange={(e) => setFormData({ ...formData, duration: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white outline-none focus:border-navy-900"
                >
                  {DURATIONS.map((d) => (
                    <option key={d} value={d}>{d}</option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Batch</label>
                <select
                  value={formData.batch}
                  onChange={(e) => setFormData({ ...formData, batch: e.target.value as StudentBatch })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white outline-none focus:border-navy-900"
                >
                  {BATCHES.map((b) => (
                    <option key={b} value={b}>{b}</option>
                  ))}
                </select>
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-4 gap-4 pt-3 border-t border-slate-100">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Total Fee (Rs.) *</label>
                <input
                  type="number"
                  min="0"
                  required
                  value={formData.totalFee}
                  onChange={(e) => setFormData({ ...formData, totalFee: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm font-mono outline-none focus:border-navy-900"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Discount (Rs.)</label>
                <input
                  type="number"
                  min="0"
                  value={formData.discount}
                  onChange={(e) => setFormData({ ...formData, discount: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm font-mono outline-none focus:border-navy-900"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  {formData.id ? 'Paid Total (Rs.)' : 'Initial Deposit (Rs.)'}
                </label>
                <input
                  type="number"
                  min="0"
                  required
                  value={formData.paid}
                  onChange={(e) => setFormData({ ...formData, paid: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm font-mono outline-none focus:border-navy-900"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                <select
                  value={formData.status}
                  onChange={(e) => setFormData({ ...formData, status: e.target.value as StudentStatus })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white outline-none focus:border-navy-900"
                >
                  {STATUSES.map((st) => (
                    <option key={st} value={st}>{st}</option>
                  ))}
                </select>
              </div>
            </div>

            <div className="flex items-center justify-between px-4 py-2.5 rounded-lg bg-slate-50 border border-slate-200 text-xs tabular-nums">
              <span className="font-medium text-slate-600">Calculated Balance Due</span>
              <span className={`font-mono text-sm font-bold ${calculatedArrears > 0 ? 'text-rose-700' : 'text-emerald-700'}`}>
                {formatCurrency(calculatedArrears)}
              </span>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Notes</label>
              <textarea
                rows={2}
                value={formData.notes}
                onChange={(e) => setFormData({ ...formData, notes: e.target.value })}
                placeholder="Optional academic or administrative remarks"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-none focus:border-navy-900 resize-none"
              />
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
};
