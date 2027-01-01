import React, { useState } from 'react';
import {
  AlertCircle,
  CheckCircle2,
  Download,
  GraduationCap,
  Info,
  WifiOff,
  X,
} from 'lucide-react';
import { ConfirmOptions, ToastMessage } from '../types';
import { useOnlineStatus, usePWAInstall } from '../hooks/usePWAInstall';
import { DEFAULT_LOGO } from '../utils/helpers';

export const AcademyLogo: React.FC<{
  src?: string;
  alt?: string;
  className?: string;
}> = ({ src, alt = 'Academy Logo', className = 'h-12 w-12' }) => {
  const [failed, setFailed] = useState(false);
  const resolved = !failed && src ? src : DEFAULT_LOGO;

  if (failed && resolved === DEFAULT_LOGO) {
    return (
      <div
        className={`${className} rounded-full bg-navy-900 text-gold-400 flex items-center justify-center shrink-0`}
        aria-label={alt}
      >
        <GraduationCap size={22} />
      </div>
    );
  }

  return (
    <img
      src={resolved}
      alt={alt}
      referrerPolicy="no-referrer"
      onError={() => setFailed(true)}
      className={`${className} rounded-full object-cover bg-white shrink-0`}
    />
  );
};

export const Modal: React.FC<{
  title: string;
  subtitle?: string;
  onClose: () => void;
  size?: 'sm' | 'md' | 'lg' | 'xl' | '2xl';
  footer?: React.ReactNode;
  children: React.ReactNode;
  printFriendly?: boolean;
}> = ({ title, subtitle, onClose, size = 'md', footer, children, printFriendly = false }) => {
  const widthMap: Record<string, string> = {
    sm: 'max-w-sm',
    md: 'max-w-md',
    lg: 'max-w-xl',
    xl: 'max-w-2xl',
    '2xl': 'max-w-4xl',
  };

  return (
    <div
      className={`fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-[2px] p-4 ${
        printFriendly ? 'print:static print:bg-white print:p-0 print:block' : ''
      }`}
      onClick={(e) => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <div
        className={`animate-modal-in bg-white border border-slate-200 rounded-2xl shadow-xl w-full ${widthMap[size]} max-h-[90vh] flex flex-col overflow-hidden ${
          printFriendly ? 'print:max-h-none print:max-w-none print:border-none print:shadow-none print:rounded-none' : ''
        }`}
      >
        <div
          className={`flex items-start justify-between gap-4 px-6 py-4 border-b border-slate-200 bg-slate-50/70 ${
            printFriendly ? 'no-print' : ''
          }`}
        >
          <div className="min-w-0">
            <h3 className="text-lg font-bold text-slate-900 leading-snug">{title}</h3>
            {subtitle && <p className="text-xs text-slate-500 mt-0.5">{subtitle}</p>}
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close modal"
            className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 transition-colors shrink-0"
          >
            <X size={18} />
          </button>
        </div>
        <div className={`flex-1 overflow-y-auto custom-scrollbar p-6 ${printFriendly ? 'print:overflow-visible print:p-0' : ''}`}>
          {children}
        </div>
        {footer && (
          <div
            className={`px-6 py-4 border-t border-slate-200 bg-slate-50/70 flex items-center justify-end gap-3 ${
              printFriendly ? 'no-print' : ''
            }`}
          >
            {footer}
          </div>
        )}
      </div>
    </div>
  );
};

export const ConfirmDialog: React.FC<{
  options: ConfirmOptions | null;
  onCancel: () => void;
}> = ({ options, onCancel }) => {
  if (!options) return null;
  return (
    <Modal
      title={options.title}
      onClose={onCancel}
      size="sm"
      footer={
        <>
          <button
            type="button"
            onClick={onCancel}
            className="px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition-colors whitespace-nowrap shrink-0"
          >
            Cancel
          </button>
          <button
            type="button"
            onClick={() => {
              options.onConfirm();
              onCancel();
            }}
            className={`px-4 py-2 text-sm font-semibold text-white rounded-lg transition-colors whitespace-nowrap shrink-0 ${
              options.danger
                ? 'bg-rose-600 hover:bg-rose-700'
                : 'bg-navy-900 hover:bg-navy-800'
            }`}
          >
            {options.confirmLabel || 'Confirm'}
          </button>
        </>
      }
    >
      <p className="text-sm text-slate-600 leading-relaxed whitespace-pre-line">{options.message}</p>
    </Modal>
  );
};

export const ToastContainer: React.FC<{
  toasts: ToastMessage[];
  onDismiss: (id: number) => void;
}> = ({ toasts, onDismiss }) => {
  if (toasts.length === 0) return null;
  return (
    <div className="fixed bottom-5 right-5 z-[60] flex flex-col gap-2 max-w-sm w-full pointer-events-none no-print px-4 sm:px-0">
      {toasts.map((t) => {
        const iconMap = {
          success: <CheckCircle2 size={16} className="text-emerald-600 shrink-0 mt-0.5" />,
          error: <AlertCircle size={16} className="text-rose-600 shrink-0 mt-0.5" />,
          warning: <AlertCircle size={16} className="text-amber-600 shrink-0 mt-0.5" />,
          info: <Info size={16} className="text-navy-700 shrink-0 mt-0.5" />,
        };
        const borderMap = {
          success: 'border-emerald-200',
          error: 'border-rose-200',
          warning: 'border-amber-200',
          info: 'border-slate-200',
        };
        return (
          <div
            key={t.id}
            role="status"
            className={`animate-toast-in pointer-events-auto bg-white border ${borderMap[t.type]} shadow-lg rounded-xl px-4 py-3 flex items-start gap-3 text-sm text-slate-800`}
          >
            {iconMap[t.type]}
            <span className="flex-1 leading-snug">{t.text}</span>
            <button
              type="button"
              onClick={() => onDismiss(t.id)}
              aria-label="Dismiss notification"
              className="text-slate-400 hover:text-slate-700 shrink-0"
            >
              <X size={14} />
            </button>
          </div>
        );
      })}
    </div>
  );
};

export const EmptyState: React.FC<{
  title: string;
  description: string;
  actionLabel?: string;
  onAction?: () => void;
}> = ({ title, description, actionLabel, onAction }) => (
  <div className="py-12 px-6 text-center">
    <p className="text-sm font-semibold text-slate-800">{title}</p>
    <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto">{description}</p>
    {actionLabel && onAction && (
      <button
        type="button"
        onClick={onAction}
        className="mt-4 inline-flex items-center px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 transition-colors"
      >
        {actionLabel}
      </button>
    )}
  </div>
);

export const StatCard: React.FC<{
  label: string;
  value: string;
  detail?: string;
  tone?: 'default' | 'positive' | 'warning' | 'danger';
  progress?: number;
}> = ({ label, value, detail, tone = 'default', progress }) => {
  const valueColor =
    tone === 'positive'
      ? 'text-emerald-700'
      : tone === 'danger'
        ? 'text-rose-700'
        : tone === 'warning'
          ? 'text-amber-700'
          : 'text-slate-900';

  return (
    <div className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col justify-between min-w-0">
      <p className="text-xs font-medium text-slate-500">{label}</p>
      <p className={`text-2xl font-bold tracking-tight tabular-nums mt-2 truncate ${valueColor}`}>
        {value}
      </p>
      {typeof progress === 'number' && (
        <div className="w-full bg-slate-100 h-1.5 rounded-full mt-3 overflow-hidden">
          <div
            className="bg-navy-900 h-full rounded-full transition-all duration-300"
            style={{ width: `${Math.max(0, Math.min(100, progress))}%` }}
          />
        </div>
      )}
      {detail && <p className="text-xs text-slate-500 mt-2 truncate">{detail}</p>}
    </div>
  );
};

export const PWAInstallButton: React.FC<{
  onInstalled?: () => void;
  compact?: boolean;
}> = ({ onInstalled, compact = false }) => {
  const { isInstallable, isInstalled, isIOS, install } = usePWAInstall();
  const [showIOSGuide, setShowIOSGuide] = useState(false);

  if (isInstalled) return null;

  if (isInstallable) {
    return (
      <button
        type="button"
        onClick={async () => {
          const accepted = await install();
          if (accepted && onInstalled) onInstalled();
        }}
        className={`inline-flex items-center gap-1.5 rounded-lg bg-navy-900 text-white hover:bg-navy-800 transition-colors font-semibold whitespace-nowrap shrink-0 ${
          compact ? 'px-3 py-1.5 text-xs' : 'px-4 py-2 text-sm'
        }`}
      >
        <Download size={14} />
        Install App
      </button>
    );
  }

  if (isIOS) {
    return (
      <>
        <button
          type="button"
          onClick={() => setShowIOSGuide(true)}
          className={`inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition-colors font-semibold whitespace-nowrap shrink-0 ${
            compact ? 'px-3 py-1.5 text-xs' : 'px-4 py-2 text-sm'
          }`}
        >
          <Download size={14} />
          Install App
        </button>

        {showIOSGuide && (
          <Modal
            title="Install on iPhone or iPad"
            onClose={() => setShowIOSGuide(false)}
            size="sm"
            footer={
              <button
                type="button"
                onClick={() => setShowIOSGuide(false)}
                className="px-4 py-2 bg-navy-900 text-white text-sm font-semibold rounded-lg"
              >
                Close
              </button>
            }
          >
            <ol className="text-sm text-slate-600 space-y-2 list-decimal list-inside">
              <li>
                Tap the <strong className="text-slate-900">Share</strong> button in your Safari toolbar.
              </li>
              <li>
                Scroll down and select <strong className="text-slate-900">Add to Home Screen</strong>.
              </li>
              <li>
                Tap <strong className="text-slate-900">Add</strong> to launch The Charagh Academy as an app.
              </li>
            </ol>
          </Modal>
        )}
      </>
    );
  }

  return null;
};

export const OfflineIndicator: React.FC = () => {
  const isOnline = useOnlineStatus();
  if (isOnline) return null;

  return (
    <div className="fixed bottom-4 left-4 z-50 flex items-center gap-2 rounded-lg bg-amber-600 px-3 py-2 text-xs font-semibold text-white shadow-lg no-print">
      <WifiOff size={14} />
      Offline mode · Using cached local data
    </div>
  );
};
