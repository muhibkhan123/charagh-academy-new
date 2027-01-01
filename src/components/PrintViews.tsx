import React, { useState } from 'react';
import { Award, Check, Printer } from 'lucide-react';
import {
  AcademySettings,
  AssessmentTest,
  FeePayment,
  PayrollRecord,
  Student,
  TestResult,
} from '../types';
import { AcademyLogo, Modal } from './UI';
import {
  calculateGrade,
  formatCurrency,
  getResultTotals,
  getStudentArrears,
  getStudentNetFee,
  todayISO,
} from '../utils/helpers';

export const PaymentReceiptModal: React.FC<{
  receipt: FeePayment;
  settings: AcademySettings;
  onClose: () => void;
}> = ({ receipt, settings, onClose }) => (
  <Modal
    title="Payment Receipt"
    subtitle={`Receipt ${receipt.receiptNo}`}
    onClose={onClose}
    size="xl"
    printFriendly
    footer={
      <>
        <button
          type="button"
          onClick={onClose}
          className="px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
        >
          Close
        </button>
        <button
          type="button"
          onClick={() => window.print()}
          className="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
        >
          <Printer size={15} /> Print Receipt
        </button>
      </>
    }
  >
    <div className="bg-white p-6 md:p-8 border border-slate-200 rounded-xl print-surface">
      <div className="flex items-start justify-between gap-4 border-b-2 border-navy-900 pb-5 mb-6">
        <div className="flex items-center gap-4">
          <AcademyLogo src={settings.logo} alt={settings.name} className="h-14 w-14 border border-slate-200" />
          <div>
            <h2 className="text-xl font-bold text-slate-900">{settings.name}</h2>
            <p className="text-xs text-slate-500">{settings.tagline}</p>
            <p className="text-xs text-slate-500 mt-0.5">
              {settings.address} · {settings.mobile}
            </p>
          </div>
        </div>
        <div className="text-right text-xs tabular-nums shrink-0">
          <p className="font-semibold text-navy-900">Official Receipt</p>
          <p className="font-mono font-bold text-slate-900 mt-1">{receipt.receiptNo}</p>
          <p className="text-slate-500 mt-0.5">{receipt.timestamp || receipt.date}</p>
        </div>
      </div>

      <div className="grid grid-cols-2 gap-6 mb-6 text-sm">
        <div>
          <p className="text-xs text-slate-500">Received From</p>
          <p className="font-bold text-slate-900 text-base mt-0.5">{receipt.studentName}</p>
          <p className="text-xs text-slate-600 font-mono tabular-nums mt-0.5">Reg ID #{receipt.studentId}</p>
        </div>
        <div className="text-right">
          <p className="text-xs text-slate-500">Course & Payment Method</p>
          <p className="font-semibold text-slate-900 mt-0.5">{receipt.course}</p>
          <p className="text-xs text-slate-600 mt-0.5">{receipt.method}</p>
        </div>
      </div>

      <table className="w-full text-sm border-collapse mb-6">
        <thead>
          <tr className="bg-slate-50 border-y border-slate-200 text-slate-600">
            <th className="py-2.5 px-3 text-left font-semibold">Description</th>
            <th className="py-2.5 px-3 text-right font-semibold">Amount</th>
          </tr>
        </thead>
        <tbody className="tabular-nums">
          <tr className="border-b border-slate-100">
            <td className="py-3 px-3 text-slate-800">
              Tuition Fee Payment {receipt.note ? `· ${receipt.note}` : ''}
            </td>
            <td className="py-3 px-3 text-right font-mono font-bold text-slate-900">
              {formatCurrency(receipt.amount)}
            </td>
          </tr>
          <tr>
            <td className="py-2.5 px-3 text-xs text-slate-500">Remaining Balance After Payment</td>
            <td className="py-2.5 px-3 text-right text-xs font-mono text-slate-600">
              {formatCurrency(receipt.arrearsAfter)}
            </td>
          </tr>
        </tbody>
      </table>

      <div className="flex items-end justify-between pt-10 border-t border-slate-200 text-xs text-slate-500">
        <div>
          <p>Received by: <span className="font-medium text-slate-800">{receipt.receivedBy}</span></p>
          <p className="mt-0.5">{settings.email}</p>
        </div>
        <div className="w-44 border-t border-slate-400 pt-2 text-center font-medium text-slate-700">
          Authorized Signature
        </div>
      </div>
    </div>
  </Modal>
);

export const FeeDemandSlipModal: React.FC<{
  student: Student;
  settings: AcademySettings;
  onClose: () => void;
}> = ({ student, settings, onClose }) => {
  const net = getStudentNetFee(student);
  const arrears = getStudentArrears(student);

  return (
    <Modal
      title="Fee Reminder Notice"
      subtitle={`Reg ID #${student.id} · ${student.name}`}
      onClose={onClose}
      size="xl"
      printFriendly
      footer={
        <>
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
          >
            Close
          </button>
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
          >
            <Printer size={15} /> Print Notice
          </button>
        </>
      }
    >
      <div className="bg-white p-6 md:p-8 border border-slate-200 rounded-xl print-surface">
        <div className="flex items-start justify-between border-b-2 border-navy-900 pb-4 mb-6">
          <div className="flex items-center gap-3">
            <AcademyLogo src={settings.logo} alt={settings.name} className="h-12 w-12 border border-slate-200" />
            <div>
              <h2 className="text-lg font-bold text-slate-900">{settings.name}</h2>
              <p className="text-xs text-slate-500">{settings.address} · {settings.mobile}</p>
            </div>
          </div>
          <div className="text-right text-xs tabular-nums">
            <p className="font-semibold text-rose-700">Fee Due Reminder</p>
            <p className="text-slate-500 mt-0.5">Issued: {todayISO()}</p>
          </div>
        </div>

        <p className="text-sm text-slate-700 leading-relaxed mb-5">
          Dear <strong>{student.name}</strong> (S/D of {student.fname}),<br />
          This is a polite reminder regarding the pending tuition fee balance for your enrollment in{' '}
          <strong>{student.category}</strong> ({student.duration}). Kindly clear the remaining dues at the academy
          accounts office at your earliest convenience.
        </p>

        <table className="w-full text-sm border border-slate-200 mb-6 tabular-nums">
          <tbody>
            <tr className="border-b border-slate-200">
              <td className="py-2.5 px-4 text-slate-600">Registration ID</td>
              <td className="py-2.5 px-4 text-right font-mono font-semibold">#{student.id}</td>
            </tr>
            <tr className="border-b border-slate-200">
              <td className="py-2.5 px-4 text-slate-600">Gross Course Fee</td>
              <td className="py-2.5 px-4 text-right font-mono">{formatCurrency(student.totalFee)}</td>
            </tr>
            <tr className="border-b border-slate-200">
              <td className="py-2.5 px-4 text-slate-600">Concession / Discount</td>
              <td className="py-2.5 px-4 text-right font-mono text-emerald-700">- {formatCurrency(student.discount)}</td>
            </tr>
            <tr className="border-b border-slate-200">
              <td className="py-2.5 px-4 text-slate-600">Net Payable Fee</td>
              <td className="py-2.5 px-4 text-right font-mono">{formatCurrency(net)}</td>
            </tr>
            <tr className="border-b border-slate-200">
              <td className="py-2.5 px-4 text-slate-600">Total Paid to Date</td>
              <td className="py-2.5 px-4 text-right font-mono">{formatCurrency(student.paid)}</td>
            </tr>
            <tr className="bg-rose-50">
              <td className="py-3 px-4 font-bold text-rose-800">Outstanding Balance Due</td>
              <td className="py-3 px-4 text-right font-mono font-bold text-rose-800">{formatCurrency(arrears)}</td>
            </tr>
          </tbody>
        </table>

        <div className="flex justify-between items-end pt-8 text-xs text-slate-500">
          <span>Accounts Office · {settings.email}</span>
          <span className="w-40 border-t border-slate-400 pt-1.5 text-center text-slate-700 font-medium">
            Accounts Officer
          </span>
        </div>
      </div>
    </Modal>
  );
};

export const StudentIdCardModal: React.FC<{
  student: Student;
  settings: AcademySettings;
  onClose: () => void;
}> = ({ student, settings, onClose }) => (
  <Modal
    title="Student ID Card"
    subtitle={`Ready to print · Reg ID #${student.id}`}
    onClose={onClose}
    size="md"
    printFriendly
    footer={
      <>
        <button
          type="button"
          onClick={onClose}
          className="px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
        >
          Close
        </button>
        <button
          type="button"
          onClick={() => window.print()}
          className="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
        >
          <Printer size={15} /> Print ID Card
        </button>
      </>
    }
  >
    <div className="mx-auto max-w-[340px] rounded-2xl border border-slate-300 overflow-hidden bg-white shadow-sm print-surface">
      <div className="bg-navy-900 text-white px-5 py-4 flex items-center gap-3">
        <AcademyLogo src={settings.logo} alt={settings.name} className="h-11 w-11 border-2 border-gold-400/70" />
        <div className="min-w-0">
          <h3 className="text-sm font-bold leading-tight truncate">{settings.name}</h3>
          <p className="text-[11px] text-blue-100 mt-0.5">Student Identity Card</p>
        </div>
      </div>

      <div className="px-5 py-5 text-center">
        {student.photo ? (
          <img
            src={student.photo}
            alt={student.name}
            className="h-24 w-24 rounded-full object-cover mx-auto border-2 border-slate-200"
          />
        ) : (
          <div className="h-24 w-24 rounded-full bg-slate-100 border-2 border-slate-200 mx-auto flex items-center justify-center text-2xl font-bold text-navy-900">
            {student.name.charAt(0).toUpperCase()}
          </div>
        )}

        <h4 className="text-lg font-bold text-slate-900 mt-3">{student.name}</h4>
        <p className="text-xs text-slate-500 mt-0.5">S/D of {student.fname}</p>
        <p className="text-xs font-mono font-semibold text-navy-900 mt-2">ID #{student.id}</p>

        <div className="mt-4 pt-4 border-t border-slate-200 text-left text-xs space-y-2">
          <div className="flex justify-between gap-3">
            <span className="text-slate-500">Course</span>
            <span className="font-semibold text-slate-900 text-right">{student.category}</span>
          </div>
          <div className="flex justify-between gap-3">
            <span className="text-slate-500">Batch</span>
            <span className="font-semibold text-slate-900">{student.batch || 'Morning'} · {student.duration}</span>
          </div>
          <div className="flex justify-between gap-3">
            <span className="text-slate-500">Contact</span>
            <span className="font-mono text-slate-800">{student.phone || 'N/A'}</span>
          </div>
          <div className="flex justify-between gap-3">
            <span className="text-slate-500">Enrolled</span>
            <span className="font-mono text-slate-800">{student.enrollDate}</span>
          </div>
        </div>
      </div>

      <div className="bg-slate-50 border-t border-slate-200 px-5 py-2.5 flex items-center justify-between text-[10px] text-slate-500">
        <span>{settings.mobile}</span>
        <span>Status: {student.status}</span>
      </div>
    </div>
  </Modal>
);

export const ResultCertificateModal: React.FC<{
  mode: 'transcript' | 'certificate';
  result: TestResult;
  student: Student | undefined;
  rank?: number;
  settings: AcademySettings;
  onClose: () => void;
}> = ({ mode: initialMode, result, student, rank, settings, onClose }) => {
  const [mode, setMode] = useState<'transcript' | 'certificate'>(initialMode);
  const { obtained, max, percentage } = getResultTotals(result);
  const gradeInfo = calculateGrade(percentage);

  return (
    <Modal
      title={mode === 'certificate' ? 'Certificate of Achievement' : 'Academic Result Card'}
      subtitle={result.testTitle}
      onClose={onClose}
      size="2xl"
      printFriendly
      footer={
        <>
          <div className="mr-auto flex items-center gap-1 p-1 bg-slate-200/70 rounded-lg no-print">
            <button
              type="button"
              onClick={() => setMode('transcript')}
              className={`px-3 py-1 text-xs font-semibold rounded-md transition-colors ${
                mode === 'transcript' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600'
              }`}
            >
              Result Card
            </button>
            <button
              type="button"
              onClick={() => setMode('certificate')}
              className={`px-3 py-1 text-xs font-semibold rounded-md transition-colors ${
                mode === 'certificate' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600'
              }`}
            >
              Certificate
            </button>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
          >
            Close
          </button>
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
          >
            <Printer size={15} /> Print {mode === 'certificate' ? 'Certificate' : 'Transcript'}
          </button>
        </>
      }
    >
      {mode === 'certificate' ? (
        <div className="bg-white border-4 border-double border-gold-500 rounded-xl p-8 md:p-12 text-center print-surface">
          <AcademyLogo src={settings.logo} alt={settings.name} className="h-20 w-20 mx-auto border border-slate-200" />
          <h2 className="text-2xl md:text-3xl font-bold text-navy-900 mt-4 tracking-tight">{settings.name}</h2>
          <p className="text-xs text-slate-500 mt-1">{settings.tagline}</p>

          <div className="my-8 py-6 border-y border-slate-200">
            <p className="text-xs font-semibold text-gold-600 tracking-widest uppercase">Certificate of Achievement</p>
            <p className="text-sm text-slate-600 mt-4">This is proudly presented to</p>
            <h3 className="text-3xl font-bold text-slate-900 mt-2">{student?.name || `Student #${result.studentId}`}</h3>
            <p className="text-xs text-slate-500 mt-1">
              Registration ID #{result.studentId} {student?.fname ? `· S/D of ${student.fname}` : ''}
            </p>
            <p className="text-sm text-slate-700 mt-5 max-w-lg mx-auto leading-relaxed">
              For successfully completing the assessment <strong>{result.testTitle}</strong>
              {student?.category ? ` in ${student.category}` : ''} with a total score of{' '}
              <strong className="font-mono">{obtained} / {max}</strong> ({percentage.toFixed(1)}%, Grade{' '}
              <strong>{gradeInfo.grade}</strong> — {gradeInfo.label})
              {rank ? `, securing Position #${rank}` : ''}.
            </p>
            {percentage >= 80 && (
              <div className="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-gold-600">
                <Award size={16} /> Honors Distinction Awarded
              </div>
            )}
          </div>

          <div className="grid grid-cols-3 gap-6 text-xs text-slate-600 pt-6">
            <div className="border-t border-slate-400 pt-2">Date: {result.date.split(',')[0]}</div>
            <div className="border-t border-slate-400 pt-2">Controller of Exams</div>
            <div className="border-t border-slate-400 pt-2">Principal / Director</div>
          </div>
        </div>
      ) : (
        <div className="bg-white border border-slate-200 rounded-xl p-6 md:p-8 print-surface">
          <div className="flex items-start justify-between border-b-2 border-navy-900 pb-5 mb-6">
            <div className="flex items-center gap-3">
              <AcademyLogo src={settings.logo} alt={settings.name} className="h-14 w-14 border border-slate-200" />
              <div>
                <h2 className="text-xl font-bold text-slate-900">{settings.name}</h2>
                <p className="text-xs text-slate-500">Official Assessment Transcript</p>
              </div>
            </div>
            <div className="text-right text-xs text-slate-500 tabular-nums">
              <p>Issued: {todayISO()}</p>
              {rank && <p className="font-semibold text-navy-900 mt-0.5">Class Rank: #{rank}</p>}
            </div>
          </div>

          <div className="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6 text-xs">
            <div>
              <p className="text-slate-500">Student Name</p>
              <p className="font-semibold text-slate-900 mt-0.5">{student?.name || 'Unknown'}</p>
            </div>
            <div>
              <p className="text-slate-500">Reg ID</p>
              <p className="font-mono font-semibold text-slate-900 mt-0.5">#{result.studentId}</p>
            </div>
            <div>
              <p className="text-slate-500">Course</p>
              <p className="font-semibold text-slate-900 mt-0.5">{student?.category || 'General'}</p>
            </div>
            <div>
              <p className="text-slate-500">Assessment Date</p>
              <p className="font-mono text-slate-900 mt-0.5">{result.date.split(',')[0]}</p>
            </div>
          </div>

          <table className="w-full text-sm border border-slate-200 mb-6 tabular-nums">
            <thead>
              <tr className="bg-slate-50 border-b border-slate-200 text-slate-600 text-xs">
                <th className="py-2.5 px-4 text-left font-semibold">Component</th>
                <th className="py-2.5 px-4 text-right font-semibold">Obtained</th>
                <th className="py-2.5 px-4 text-right font-semibold">Maximum</th>
              </tr>
            </thead>
            <tbody>
              <tr className="border-b border-slate-100">
                <td className="py-2.5 px-4 text-slate-800">Written / MCQ Examination</td>
                <td className="py-2.5 px-4 text-right font-mono">{result.score}</td>
                <td className="py-2.5 px-4 text-right font-mono text-slate-500">{result.total}</td>
              </tr>
              <tr className="border-b border-slate-100">
                <td className="py-2.5 px-4 text-slate-800">
                  Speech & Oral Evaluation {result.speechCategory ? `(${result.speechCategory})` : ''}
                </td>
                <td className="py-2.5 px-4 text-right font-mono">{result.speechMarks || 0}</td>
                <td className="py-2.5 px-4 text-right font-mono text-slate-500">{result.totalSpeechMax || 0}</td>
              </tr>
              <tr className="bg-slate-50 font-bold">
                <td className="py-3 px-4 text-slate-900">Grand Total</td>
                <td className="py-3 px-4 text-right font-mono text-navy-900">{obtained}</td>
                <td className="py-3 px-4 text-right font-mono text-slate-700">{max}</td>
              </tr>
            </tbody>
          </table>

          <div className="flex flex-wrap items-center justify-between gap-4 text-sm border-b border-slate-200 pb-5 mb-6">
            <span>Percentage: <strong className="font-mono">{percentage.toFixed(1)}%</strong></span>
            <span>Grade: <strong className={gradeInfo.colorClass}>{gradeInfo.grade} ({gradeInfo.label})</strong></span>
          </div>

          {result.speechDescription && (
            <div className="mb-8 text-xs text-slate-600 bg-slate-50 p-4 rounded-lg border border-slate-200">
              <p className="font-semibold text-slate-800 mb-1">Instructor Remarks</p>
              <p>{result.speechDescription}</p>
            </div>
          )}

          <div className="flex justify-between pt-8 text-xs text-slate-500">
            <span className="w-40 border-t border-slate-400 pt-1.5 text-center">Class Instructor</span>
            <span className="w-40 border-t border-slate-400 pt-1.5 text-center">Principal Signature</span>
          </div>
        </div>
      )}
    </Modal>
  );
};

export const ExamPaperPrintModal: React.FC<{
  test: AssessmentTest;
  settings: AcademySettings;
  onClose: () => void;
}> = ({ test, settings, onClose }) => {
  const [showKey, setShowKey] = useState(false);
  const totalMarks = test.questions.reduce((sum, q) => sum + (Number(q.marks) || 1), 0);

  return (
    <Modal
      title="Printable Question Paper"
      subtitle={test.title}
      onClose={onClose}
      size="2xl"
      printFriendly
      footer={
        <>
          <label className="mr-auto flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer no-print">
            <input
              type="checkbox"
              checked={showKey}
              onChange={(e) => setShowKey(e.target.checked)}
              className="rounded border-slate-300 text-navy-900"
            />
            Include Answer Key
          </label>
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
          >
            Close
          </button>
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
          >
            <Printer size={15} /> Print Paper
          </button>
        </>
      }
    >
      <div className="bg-white p-6 md:p-8 border border-slate-200 rounded-xl print-surface">
        <div className="text-center border-b-2 border-navy-900 pb-4 mb-6">
          <h2 className="text-xl font-bold text-slate-900">{settings.name}</h2>
          <p className="text-sm font-semibold text-slate-800 mt-1">{test.title}</p>
          <p className="text-xs text-slate-500 mt-1">
            {test.category} · Total Questions: {test.questions.length} · Total Marks: {totalMarks} · Time: {test.timePerQuestion}s / question
          </p>
        </div>

        <div className="grid grid-cols-2 gap-4 text-xs text-slate-700 border-b border-slate-200 pb-4 mb-6">
          <div>Student Name: ______________________________</div>
          <div>Reg ID / Roll No: ________________________</div>
        </div>

        <ol className="space-y-5 text-sm">
          {test.questions.map((q, idx) => (
            <li key={idx} className="break-inside-avoid">
              <div className="flex justify-between gap-4 font-semibold text-slate-900">
                <span>
                  {idx + 1}. {q.q}
                </span>
                <span className="text-xs font-mono text-slate-500 shrink-0">[{q.marks} Marks]</span>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 mt-2 pl-4 text-xs text-slate-700">
                {q.options.map((opt, oi) => {
                  const isCorrect = showKey && oi === q.correct;
                  return (
                    <div
                      key={oi}
                      className={`py-1 px-2 rounded flex items-center gap-1.5 ${
                        isCorrect ? 'bg-emerald-50 text-emerald-800 font-semibold' : ''
                      }`}
                    >
                      <span className="font-mono font-semibold">{String.fromCharCode(65 + oi)}.</span>
                      <span>{opt}</span>
                      {isCorrect && <Check size={13} className="ml-auto text-emerald-600" />}
                    </div>
                  );
                })}
              </div>
            </li>
          ))}
        </ol>
      </div>
    </Modal>
  );
};

export const SalarySlipModal: React.FC<{
  record: PayrollRecord;
  settings: AcademySettings;
  onClose: () => void;
}> = ({ record, settings, onClose }) => {
  const absentDeduction = record.absentDays > 0 ? Math.round((record.baseSalary / 30) * record.absentDays) : 0;

  return (
    <Modal
      title="Official Salary Slip"
      subtitle={`${record.slipNo} · ${record.month}`}
      onClose={onClose}
      size="xl"
      printFriendly
      footer={
        <>
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
          >
            Close
          </button>
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
          >
            <Printer size={15} /> Print Salary Slip
          </button>
        </>
      }
    >
      <div className="bg-white p-6 md:p-8 border border-slate-200 rounded-xl print-surface">
        <div className="flex items-start justify-between gap-4 border-b-2 border-navy-900 pb-5 mb-6">
          <div className="flex items-center gap-4">
            <AcademyLogo src={settings.logo} alt={settings.name} className="h-14 w-14 border border-slate-200" />
            <div>
              <h2 className="text-xl font-bold text-slate-900">{settings.name}</h2>
              <p className="text-xs text-slate-500">{settings.address} · {settings.mobile}</p>
            </div>
          </div>
          <div className="text-right text-xs tabular-nums shrink-0">
            <p className="font-semibold text-navy-900">Salary Slip</p>
            <p className="font-mono font-bold text-slate-900 mt-1">{record.slipNo}</p>
            <p className="text-slate-500 mt-0.5">Month: {record.month}</p>
          </div>
        </div>

        <div className="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6 text-xs">
          <div>
            <p className="text-slate-500">Employee Name</p>
            <p className="font-bold text-slate-900 mt-0.5">{record.staffName}</p>
          </div>
          <div>
            <p className="text-slate-500">Designation</p>
            <p className="font-semibold text-slate-800 mt-0.5">{record.designation}</p>
          </div>
          <div>
            <p className="text-slate-500">Status</p>
            <p className={`font-semibold mt-0.5 ${record.status === 'Paid' ? 'text-emerald-700' : 'text-amber-700'}`}>
              {record.status}{record.paidDate ? ` (${record.paidDate})` : ''}
            </p>
          </div>
          <div>
            <p className="text-slate-500">Method</p>
            <p className="font-semibold text-slate-800 mt-0.5">{record.method || '—'}</p>
          </div>
        </div>

        <table className="w-full text-sm border border-slate-200 mb-6 tabular-nums">
          <thead>
            <tr className="bg-slate-50 border-b border-slate-200 text-xs text-slate-600">
              <th className="py-2.5 px-4 text-left font-semibold">Component</th>
              <th className="py-2.5 px-4 text-right font-semibold">Earnings</th>
              <th className="py-2.5 px-4 text-right font-semibold">Deductions</th>
            </tr>
          </thead>
          <tbody>
            <tr className="border-b border-slate-100">
              <td className="py-2.5 px-4 text-slate-800">Monthly Basic Salary</td>
              <td className="py-2.5 px-4 text-right font-mono">{formatCurrency(record.baseSalary)}</td>
              <td className="py-2.5 px-4 text-right font-mono text-slate-400">—</td>
            </tr>
            <tr className="border-b border-slate-100">
              <td className="py-2.5 px-4 text-slate-800">Bonus / Allowances</td>
              <td className="py-2.5 px-4 text-right font-mono text-emerald-700">{record.bonus > 0 ? formatCurrency(record.bonus) : '—'}</td>
              <td className="py-2.5 px-4 text-right font-mono text-slate-400">—</td>
            </tr>
            <tr className="border-b border-slate-100">
              <td className="py-2.5 px-4 text-slate-800">Manual Deductions</td>
              <td className="py-2.5 px-4 text-right font-mono text-slate-400">—</td>
              <td className="py-2.5 px-4 text-right font-mono text-rose-700">{record.deductions > 0 ? formatCurrency(record.deductions) : '—'}</td>
            </tr>
            <tr className="border-b border-slate-100">
              <td className="py-2.5 px-4 text-slate-800">Unpaid Absences ({record.absentDays} day{record.absentDays === 1 ? '' : 's'})</td>
              <td className="py-2.5 px-4 text-right font-mono text-slate-400">—</td>
              <td className="py-2.5 px-4 text-right font-mono text-rose-700">{absentDeduction > 0 ? formatCurrency(absentDeduction) : '—'}</td>
            </tr>
            <tr className="bg-slate-50 font-bold">
              <td className="py-3 px-4 text-slate-900">Net Payable Salary</td>
              <td colSpan={2} className="py-3 px-4 text-right font-mono text-base text-navy-900">
                {formatCurrency(record.netSalary)}
              </td>
            </tr>
          </tbody>
        </table>

        {record.note && (
          <p className="text-xs text-slate-600 bg-slate-50 border border-slate-200 rounded-lg p-3 mb-6">
            <strong>Note:</strong> {record.note}
          </p>
        )}

        <div className="flex justify-between items-end pt-10 text-xs text-slate-500">
          <span className="w-40 border-t border-slate-400 pt-1.5 text-center text-slate-700 font-medium">Employee Signature</span>
          <span className="w-40 border-t border-slate-400 pt-1.5 text-center text-slate-700 font-medium">Principal / Accounts</span>
        </div>
      </div>
    </Modal>
  );
};

export const HonorRollModal: React.FC<{
  testTitle: string;
  results: TestResult[];
  students: Student[];
  ranks: Record<number, number>;
  settings: AcademySettings;
  onClose: () => void;
}> = ({ testTitle, results, students, ranks, settings, onClose }) => {
  const sorted = [...results].sort((a, b) => getResultTotals(b).obtained - getResultTotals(a).obtained);

  return (
    <Modal
      title="Printable Honor Roll"
      subtitle={testTitle}
      onClose={onClose}
      size="2xl"
      printFriendly
      footer={
        <>
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
          >
            Close
          </button>
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
          >
            <Printer size={15} /> Print Honor Roll
          </button>
        </>
      }
    >
      <div className="bg-white p-6 md:p-8 border-2 border-navy-900/20 rounded-xl print-surface">
        <div className="text-center border-b-2 border-navy-900 pb-5 mb-6">
          <AcademyLogo src={settings.logo} alt={settings.name} className="h-14 w-14 mx-auto border border-slate-200" />
          <h2 className="text-xl font-bold text-navy-900 mt-3">{settings.name}</h2>
          <p className="text-xs font-semibold uppercase tracking-widest text-gold-600 mt-1">
            Official Merit & Honor Roll
          </p>
          <p className="text-sm font-semibold text-slate-800 mt-1">{testTitle}</p>
          <p className="text-xs text-slate-500 mt-0.5">Published: {todayISO()}</p>
        </div>

        <table className="w-full text-sm border border-slate-200 tabular-nums">
          <thead>
            <tr className="bg-slate-50 border-b border-slate-200 text-xs text-slate-600">
              <th className="py-2.5 px-3 text-center font-semibold">Rank</th>
              <th className="py-2.5 px-3 text-left font-semibold">Student</th>
              <th className="py-2.5 px-3 text-left font-semibold">Course</th>
              <th className="py-2.5 px-3 text-right font-semibold">Score</th>
              <th className="py-2.5 px-3 text-right font-semibold">%</th>
              <th className="py-2.5 px-3 text-center font-semibold">Grade</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {sorted.map((r) => {
              const st = students.find((s) => s.id === r.studentId);
              const { obtained, max, percentage } = getResultTotals(r);
              const g = calculateGrade(percentage);
              const rank = ranks[r.id];
              return (
                <tr key={r.id} className={rank <= 3 ? 'bg-gold-50/50' : ''}>
                  <td className="py-2.5 px-3 text-center font-mono font-bold text-navy-900">#{rank}</td>
                  <td className="py-2.5 px-3 font-semibold text-slate-900">
                    {st?.name || `Student #${r.studentId}`}
                    <span className="ml-1.5 font-mono text-[11px] font-normal text-slate-500">#{r.studentId}</span>
                  </td>
                  <td className="py-2.5 px-3 text-xs text-slate-600">{st?.category || '—'}</td>
                  <td className="py-2.5 px-3 text-right font-mono">{obtained}/{max}</td>
                  <td className="py-2.5 px-3 text-right font-mono">{percentage.toFixed(1)}%</td>
                  <td className={`py-2.5 px-3 text-center font-bold ${g.colorClass}`}>{g.grade}</td>
                </tr>
              );
            })}
          </tbody>
        </table>

        <div className="flex justify-between pt-10 text-xs text-slate-600">
          <span className="w-40 border-t border-slate-400 pt-1.5 text-center">Controller of Exams</span>
          <span className="w-40 border-t border-slate-400 pt-1.5 text-center">Principal Signature</span>
        </div>
      </div>
    </Modal>
  );
};
