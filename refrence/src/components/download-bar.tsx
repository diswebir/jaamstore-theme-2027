'use client';
import { useEffect, useState } from 'react';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { Check, Download, FolderArchive, Send } from 'lucide-react';

const DOWNLOAD_URL = '/api/download-project';
const DOWNLOAD_FILENAME = 'jaamstore-project.zip';

function useDownloadFeedback() {
  const [started, setStarted] = useState(false);
  useEffect(() => {
    if (!started) return;
    const timer = setTimeout(() => setStarted(false), 3500);
    return () => clearTimeout(timer);
  }, [started]);
  return { started, trigger: () => setStarted(true) };
}

export function ProjectDownloadBar({ sizeLabel }: { sizeLabel?: string }) {
  const { started, trigger } = useDownloadFeedback();
  const pathname = usePathname();
  const onTelegramPage = pathname === '/telegram';

  return (
    <div className="download-bar" role="region" aria-label="دریافت سورس کامل پروژه">
      <div className="wrap download-bar-inner">
        <div className="download-bar-text">
          <FolderArchive size={18} aria-hidden="true" />
          <strong>
            سورس <span className="download-bar-word">کامل </span>پروژه
          </strong>
          <span className="download-bar-detail">
            فرانت‌اند، بک‌اند، پایگاه داده، آرشیو داده‌ها و تصاویر
          </span>
        </div>
        <div className="download-bar-actions">
          <Link
            className={`download-bar-btn ${onTelegramPage ? 'is-active' : ''}`}
            href="/telegram"
            aria-current={onTelegramPage ? 'page' : undefined}
            aria-label="ارسال فایل زیپ پروژه به تلگرام"
          >
            <Send size={15} aria-hidden="true" />
            <span>ارسال به تلگرام</span>
          </Link>
          <a
            className={`download-bar-btn is-secondary ${started ? 'is-started' : ''}`}
            href={DOWNLOAD_URL}
            download={DOWNLOAD_FILENAME}
            target="_blank"
            rel="noopener noreferrer"
            onClick={trigger}
            aria-label="دانلود فایل زیپ کامل پروژه"
          >
            {started ? (
              <Check size={15} aria-hidden="true" />
            ) : (
              <Download size={15} aria-hidden="true" />
            )}
            <span className="download-btn-label">
              {started ? 'آغاز شد' : 'دانلود زیپ'}
            </span>
            {sizeLabel && !started && <small>{sizeLabel}</small>}
          </a>
        </div>
      </div>
    </div>
  );
}

export function FooterDownloadButton({ sizeLabel }: { sizeLabel?: string }) {
  const { started, trigger } = useDownloadFeedback();
  return (
    <>
      <Link
        className="footer-download"
        href="/telegram"
        aria-label="ارسال فایل زیپ کامل پروژه به تلگرام"
      >
        <Send size={16} aria-hidden="true" />
        <span>ارسال زیپ به تلگرام</span>
      </Link>
      <a
        className="footer-download is-secondary"
        href={DOWNLOAD_URL}
        download={DOWNLOAD_FILENAME}
        target="_blank"
        rel="noopener noreferrer"
        onClick={trigger}
        aria-label="دانلود فایل زیپ کامل پروژه"
      >
        {started ? <Check size={16} aria-hidden="true" /> : <Download size={16} aria-hidden="true" />}
        <span>{started ? 'دانلود آغاز شد' : 'دانلود زیپ'}</span>
        {sizeLabel && !started && <small>{sizeLabel}</small>}
      </a>
    </>
  );
}
