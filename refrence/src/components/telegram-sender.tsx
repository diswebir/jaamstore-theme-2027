'use client';

import { useRef, useState, useSyncExternalStore, type FormEvent } from 'react';
import Link from 'next/link';
import {
  AlertCircle,
  ArrowRight,
  Check,
  CircleCheckBig,
  Copy,
  Download,
  ExternalLink,
  Eye,
  EyeOff,
  FolderArchive,
  Hash,
  KeyRound,
  LoaderCircle,
  RotateCcw,
  Send,
  ShieldCheck,
  Wifi,
} from 'lucide-react';
import type { ArchiveInfo } from '@/lib/archive';
import { fa, latin } from '@/lib/catalog';
import { Crumbs } from './ui';

const TOKEN_PATTERN = /^\d{5,20}:[A-Za-z0-9_-]{20,100}$/;
const CHAT_ID_PATTERN = /^-?\d{4,20}$/;
const USERNAME_PATTERN = /^[A-Za-z0-9_]{3,64}$/;
const INVISIBLE_CHARS = /[\u200b-\u200f\u202a-\u202e\u2066-\u2069\ufeff]/g;

type SendSuccess = {
  botName: string;
  botUsername: string;
  recipient: string;
  messageId: number | null;
  fileName: string;
  sizeLabel: string;
  fileCount: number | null;
  sentAt: string;
};

type TestSuccess = {
  botName: string;
  botUsername: string;
  chatVerified: boolean;
};

const emptySubscribe = () => () => {};
function useOrigin(): string {
  return useSyncExternalStore(
    emptySubscribe,
    () => window.location.origin,
    () => '',
  );
}

function normalizeToken(value: string): string {
  return latin(value)
    .replace(INVISIBLE_CHARS, '')
    .trim()
    .replace(/^bot(?=\d+:)/i, '');
}

function normalizeChatId(value: string): string {
  return latin(value)
    .replace(INVISIBLE_CHARS, '')
    .replace(/[−–—]/g, '-')
    .replace(/\s+/g, '')
    .trim();
}

function safeBotUrl(username?: string): string | null {
  if (!username || !USERNAME_PATTERN.test(username)) return null;
  return `https://t.me/${username}`;
}

export function TelegramSender({ archive }: { archive: ArchiveInfo | null }) {
  const [token, setToken] = useState('');
  const [chatId, setChatId] = useState('');
  const [showToken, setShowToken] = useState(false);
  const [busy, setBusy] = useState<'idle' | 'test' | 'send'>('idle');
  const [error, setError] = useState<{ message: string; botUsername?: string } | null>(null);
  const [testResult, setTestResult] = useState<TestSuccess | null>(null);
  const [sendResult, setSendResult] = useState<SendSuccess | null>(null);
  const [copied, setCopied] = useState(false);

  const tokenRef = useRef<HTMLInputElement>(null);
  const chatRef = useRef<HTMLInputElement>(null);
  const directInputRef = useRef<HTMLInputElement>(null);

  const origin = useOrigin();
  const staticPath = `/downloads/${archive?.filename || 'jaamstore-project.zip'}`;
  const directUrl = origin ? `${origin}${staticPath}` : staticPath;

  function validate(requireChatId: boolean): { cleanToken: string; cleanChatId: string } | null {
    const cleanToken = normalizeToken(token);
    const cleanChatId = normalizeChatId(chatId);

    if (!cleanToken) {
      setError({ message: 'لطفاً کلید دسترسی (توکن) ربات تلگرام را وارد کنید.' });
      tokenRef.current?.focus();
      return null;
    }
    if (!TOKEN_PATTERN.test(cleanToken)) {
      setError({
        message:
          'فرمت کلید دسترسی ربات درست نیست. توکن را کامل از @BotFather کپی کنید (شامل عدد، دو نقطه و رشته حروف).',
      });
      tokenRef.current?.focus();
      return null;
    }
    if (requireChatId || cleanChatId.length > 0) {
      if (!cleanChatId) {
        setError({ message: 'لطفاً آیدی عددی تلگرام خود را وارد کنید.' });
        chatRef.current?.focus();
        return null;
      }
      if (!CHAT_ID_PATTERN.test(cleanChatId)) {
        setError({
          message:
            'آیدی عددی معتبر نیست. فقط عدد آیدی تلگرام خود (بدون @) را وارد کنید؛ اعداد فارسی یا انگلیسی هر دو پذیرفته می‌شوند.',
        });
        chatRef.current?.focus();
        return null;
      }
    }
    return { cleanToken, cleanChatId };
  }

  async function runAction(action: 'test' | 'send') {
    if (busy !== 'idle') return;
    setError(null);
    if (action === 'send') {
      setSendResult(null);
      setTestResult(null);
    } else {
      setTestResult(null);
    }

    const valid = validate(action === 'send');
    if (!valid) return;

    setBusy(action);
    try {
      const response = await fetch('/api/send-telegram', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        cache: 'no-store',
        body: JSON.stringify({
          action,
          token: valid.cleanToken,
          chatId: valid.cleanChatId,
        }),
      });
      const data = await response.json().catch(() => ({}));

      if (!response.ok || !data.ok) {
        setError({
          message: data.error || 'ارسال به تلگرام انجام نشد. لطفاً دوباره تلاش کنید.',
          botUsername: typeof data.botUsername === 'string' ? data.botUsername : undefined,
        });
        return;
      }

      if (action === 'test') {
        setTestResult({
          botName: data.botName,
          botUsername: data.botUsername,
          chatVerified: Boolean(data.chatVerified),
        });
      } else {
        setSendResult({
          botName: data.botName,
          botUsername: data.botUsername,
          recipient: data.recipient,
          messageId: data.messageId,
          fileName: data.fileName,
          sizeLabel: data.sizeLabel,
          fileCount: data.fileCount,
          sentAt: data.sentAt,
        });
      }
    } catch {
      setError({
        message: 'ارتباط با سرور برقرار نشد. لطفاً اتصال اینترنت را بررسی کرده و دوباره تلاش کنید.',
      });
    } finally {
      setBusy('idle');
    }
  }

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void runAction('send');
  }

  function handleClear() {
    setToken('');
    setChatId('');
    setError(null);
    setTestResult(null);
    setSendResult(null);
    tokenRef.current?.focus();
  }

  async function copyDirectLink() {
    try {
      await navigator.clipboard.writeText(directUrl);
      setCopied(true);
      setTimeout(() => setCopied(false), 2500);
    } catch {
      const input = directInputRef.current;
      if (input) {
        input.focus();
        input.select();
        try {
          if (document.execCommand('copy')) {
            setCopied(true);
            setTimeout(() => setCopied(false), 2500);
          }
        } catch {
          // Leave text selected so the user can copy manually.
        }
      }
    }
  }

  const errorBotUrl = safeBotUrl(error?.botUsername);
  const successBotUrl = safeBotUrl(sendResult?.botUsername);
  const isBusy = busy !== 'idle';

  return (
    <div className="wrap inner-page telegram-page">
      <Crumbs items={['ارسال فایل زیپ به تلگرام']} />

      <div className="telegram-hero">
        <div className="telegram-hero-icon" aria-hidden="true">
          <Send size={28} />
        </div>
        <div>
          <h1>ارسال فایل زیپ پروژه به تلگرام</h1>
          <p>
            کلید دسترسی ربات و آیدی عددی خود را وارد کنید تا سورس کامل پروژه (فرانت‌اند، بک‌اند،
            پایگاه داده، داده‌ها و تصاویر) مستقیم به تلگرام شما فرستاده شود.
          </p>
        </div>
      </div>

      <div className="telegram-layout">
        <section className="form-panel telegram-form-card" aria-label="فرم ارسال فایل زیپ به تلگرام">
          <div className="archive-pill">
            <span className="archive-pill-icon" aria-hidden="true">
              <FolderArchive size={22} />
            </span>
            <div className="archive-pill-info">
              <strong dir="ltr">{archive?.filename || 'jaamstore-project.zip'}</strong>
              <span>
                {archive?.sizeLabel || 'آماده ساخت و ارسال'}
                {archive?.fileCount ? ` • ${fa(archive.fileCount)} فایل` : ''}
                {' • کامل و بدون پوشه‌های اضافی'}
              </span>
            </div>
            <span className="archive-pill-status">آماده ارسال</span>
          </div>

          <form className="telegram-form" onSubmit={handleSubmit} noValidate>
            <div className="tg-field">
              <label htmlFor="tg-bot-token">
                <KeyRound size={17} aria-hidden="true" />
                کلید دسترسی ربات تلگرام (توکن)
              </label>
              <div className="tg-token-wrap">
                <input
                  ref={tokenRef}
                  id="tg-bot-token"
                  name="token"
                  type={showToken ? 'text' : 'password'}
                  dir="ltr"
                  autoComplete="off"
                  autoCapitalize="off"
                  autoCorrect="off"
                  spellCheck={false}
                  required
                  disabled={isBusy}
                  value={token}
                  onChange={(e) => {
                    setToken(e.target.value);
                    setError(null);
                    setTestResult(null);
                  }}
                  placeholder="1234567890:ABCdefGHIjklMNOpqrsTUVwxyz"
                />
                <button
                  type="button"
                  className="tg-eye-btn"
                  onClick={() => setShowToken((prev) => !prev)}
                  aria-label={showToken ? 'مخفی کردن کلید دسترسی' : 'نمایش کلید دسترسی'}
                  title={showToken ? 'مخفی کردن' : 'نمایش'}
                >
                  {showToken ? <EyeOff size={19} /> : <Eye size={19} />}
                </button>
              </div>
              <small>
                کلید دسترسی را از ربات <bdi>@BotFather</bdi> در تلگرام کپی کنید.
              </small>
            </div>

            <div className="tg-field">
              <label htmlFor="tg-chat-id">
                <Hash size={17} aria-hidden="true" />
                آیدی عددی تلگرام شما
              </label>
              <input
                ref={chatRef}
                id="tg-chat-id"
                name="chatId"
                type="text"
                dir="ltr"
                inputMode="numeric"
                autoComplete="off"
                spellCheck={false}
                required
                disabled={isBusy}
                value={chatId}
                onChange={(e) => {
                  setChatId(e.target.value);
                  setError(null);
                  setTestResult(null);
                }}
                placeholder="123456789"
              />
              <small>
                فقط عدد (از <bdi>@userinfobot</bdi> قابل دریافت است). برای گروه یا کانال، آیدی منفی
                هم پشتیبانی می‌شود.
              </small>
            </div>

            {error && (
              <div className="tg-alert is-error" role="alert">
                <AlertCircle size={20} aria-hidden="true" />
                <div>
                  <p>{error.message}</p>
                  {errorBotUrl && (
                    <a href={errorBotUrl} target="_blank" rel="noopener noreferrer">
                      باز کردن <bdi>@{error.botUsername}</bdi> در تلگرام برای زدن شروع
                      <ExternalLink size={14} />
                    </a>
                  )}
                </div>
              </div>
            )}

            {testResult && (
              <div className="tg-alert is-info" role="status">
                <CircleCheckBig size={20} aria-hidden="true" />
                <div>
                  <strong>
                    اتصال به ربات «{testResult.botName}»
                    {testResult.botUsername ? (
                      <>
                        {' '}
                        (<bdi>@{testResult.botUsername}</bdi>)
                      </>
                    ) : null}{' '}
                    برقرار است.
                  </strong>
                  <p>
                    {testResult.chatVerified
                      ? 'دسترسی به آیدی عددی شما هم تأیید شد. اکنون روی دکمه «ارسال فایل زیپ» بزنید.'
                      : 'برای ارسال فایل، آیدی عددی خود را نیز وارد کنید و دکمه «ارسال فایل زیپ» را بزنید.'}
                  </p>
                </div>
              </div>
            )}

            {sendResult && (
              <div className="tg-alert is-success" role="status">
                <CircleCheckBig size={24} aria-hidden="true" />
                <div>
                  <strong>فایل زیپ با موفقیت به تلگرام شما ارسال شد!</strong>
                  <p>
                    فایل <bdi>{sendResult.fileName}</bdi> ({sendResult.sizeLabel}
                    {sendResult.fileCount ? `، ${fa(sendResult.fileCount)} فایل` : ''}) از طریق ربات{' '}
                    {sendResult.botUsername ? <bdi>@{sendResult.botUsername}</bdi> : sendResult.botName}{' '}
                    برای «{sendResult.recipient}» فرستاده شد.
                  </p>
                  {sendResult.messageId !== null && (
                    <span className="tg-meta">
                      شماره پیام در تلگرام: {fa(sendResult.messageId)}
                    </span>
                  )}
                  <div className="tg-success-actions">
                    {successBotUrl && (
                      <a
                        className="button dark"
                        href={successBotUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                      >
                        مشاهده در تلگرام <ExternalLink size={16} />
                      </a>
                    )}
                    <button type="button" className="button outline" onClick={handleClear}>
                      <RotateCcw size={16} />
                      پاک کردن فرم
                    </button>
                  </div>
                </div>
              </div>
            )}

            <div className="tg-actions">
              <button type="submit" className="button yellow tg-submit" disabled={isBusy}>
                {busy === 'send' ? (
                  <>
                    <LoaderCircle className="spin" size={19} aria-hidden="true" />
                    در حال ارسال فایل زیپ…
                  </>
                ) : (
                  <>
                    <Send size={18} aria-hidden="true" />
                    ارسال فایل زیپ به تلگرام
                  </>
                )}
              </button>
              <button
                type="button"
                className="button outline tg-test"
                disabled={isBusy}
                onClick={() => void runAction('test')}
              >
                {busy === 'test' ? (
                  <>
                    <LoaderCircle className="spin" size={17} aria-hidden="true" />
                    در حال بررسی…
                  </>
                ) : (
                  <>
                    <Wifi size={17} aria-hidden="true" />
                    بررسی اتصال
                  </>
                )}
              </button>
            </div>

            {busy === 'send' && (
              <p className="tg-progress-note" role="status">
                فایل در حال بارگذاری مستقیم از سرور به تلگرام است؛ لطفاً چند ثانیه صبر کنید و این
                صفحه را نبندید.
              </p>
            )}
          </form>

          <div className="tg-privacy">
            <ShieldCheck size={19} aria-hidden="true" />
            <p>
              کلید دسترسی ربات و آیدی عددی شما در پایگاه داده یا مرورگر ذخیره نمی‌شوند و فقط برای
              همین ارسال استفاده می‌شوند. پس از دریافت فایل می‌توانید توکن را در{' '}
              <bdi>@BotFather</bdi> باطل یا تعویض کنید.
            </p>
          </div>
        </section>

        <aside className="telegram-side">
          <div className="tg-side-card">
            <h2>راهنمای سریع در ۳ قدم</h2>
            <ol className="tg-steps">
              <li>
                <span>۱</span>
                <div>
                  <strong>ساخت ربات و گرفتن کلید</strong>
                  <p>
                    در تلگرام به <bdi>@BotFather</bdi> پیام دهید، دستور <bdi>/newbot</bdi> را
                    بفرستید و کلید دسترسی (توکن) را کپی کنید.
                  </p>
                </div>
              </li>
              <li>
                <span>۲</span>
                <div>
                  <strong>استارت کردن ربات (مهم)</strong>
                  <p>
                    حتماً وارد ربات خود شوید و دکمه شروع (<bdi>/start</bdi>) را بزنید تا ربات اجازه
                    ارسال فایل به شما را داشته باشد.
                  </p>
                </div>
              </li>
              <li>
                <span>۳</span>
                <div>
                  <strong>دریافت آیدی عددی و ارسال</strong>
                  <p>
                    از ربات <bdi>@userinfobot</bdi> آیدی عددی خود را بگیرید، در فرم بگذارید و روی
                    «ارسال فایل زیپ به تلگرام» بزنید.
                  </p>
                </div>
              </li>
            </ol>
          </div>

          <div className="tg-side-card tg-direct-card">
            <h2>دانلود مستقیم در تب جدید</h2>
            <p>
              اگر مرورگر داخل پنجره پیش‌نمایش اجازه دانلود نمی‌دهد، لینک مستقیم زیر را کپی کرده و در
              یک تب جدید باز کنید.
            </p>
            <div className="tg-copy-row">
              <input
                ref={directInputRef}
                type="text"
                readOnly
                dir="ltr"
                value={directUrl}
                aria-label="لینک مستقیم دانلود فایل زیپ"
                onFocus={(e) => e.currentTarget.select()}
              />
              <button
                type="button"
                className="button outline"
                onClick={() => void copyDirectLink()}
                aria-label="کپی لینک مستقیم دانلود"
              >
                {copied ? <Check size={16} /> : <Copy size={16} />}
                {copied ? 'کپی شد' : 'کپی'}
              </button>
            </div>
            <a
              className="button outline tg-open-link"
              href="/api/download-project"
              download={archive?.filename || 'jaamstore-project.zip'}
              target="_blank"
              rel="noopener noreferrer"
            >
              <Download size={16} />
              تلاش برای دانلود در تب جدید
            </a>
          </div>

          <Link href="/" className="tg-back-link">
            <ArrowRight size={16} />
            بازگشت به صفحه اصلی فروشگاه
          </Link>
        </aside>
      </div>
    </div>
  );
}
