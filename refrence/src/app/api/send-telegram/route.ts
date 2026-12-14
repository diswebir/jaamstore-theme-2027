import { promises as fs } from 'node:fs';
import { NextRequest, NextResponse } from 'next/server';
import {
  ARCHIVE_FILENAME,
  TELEGRAM_MAX_DOCUMENT_BYTES,
  formatPersianMegabytes,
  resolveArchive,
} from '@/lib/archive';
import { fa, latin } from '@/lib/catalog';

export const runtime = 'nodejs';
export const dynamic = 'force-dynamic';
export const maxDuration = 120;

const TELEGRAM_API_ORIGIN = 'https://api.telegram.org';
const TOKEN_PATTERN = /^\d{5,20}:[A-Za-z0-9_-]{20,100}$/;
const CHAT_ID_PATTERN = /^-?\d{4,20}$/;
const INVISIBLE_CHARS = /[\u200b-\u200f\u202a-\u202e\u2066-\u2069\ufeff]/g;

type TelegramResponse<T = unknown> = {
  ok?: boolean;
  result?: T;
  error_code?: number;
  description?: string;
};

type TelegramBotUser = {
  id?: number;
  first_name?: string;
  username?: string;
};

type TelegramMessage = {
  message_id?: number;
  date?: number;
  chat?: {
    id?: number;
    first_name?: string;
    last_name?: string;
    title?: string;
    username?: string;
  };
  document?: {
    file_name?: string;
    file_size?: number;
  };
};

function cleanToken(raw: unknown): string {
  return latin(String(raw ?? ''))
    .replace(INVISIBLE_CHARS, '')
    .trim()
    .replace(/^bot(?=\d+:)/i, '');
}

function cleanChatId(raw: unknown): string {
  return latin(String(raw ?? ''))
    .replace(INVISIBLE_CHARS, '')
    .replace(/[−–—]/g, '-')
    .replace(/\s+/g, '')
    .trim();
}

function sanitizeText(text: string, token: string): string {
  if (!token) return text;
  return text.split(token).join('[REDACTED]');
}

function translateTelegramError(
  status: number,
  description: string,
  botUsername?: string,
): { message: string; httpStatus: number } {
  const desc = description.toLowerCase();
  const botRef = botUsername ? ` (@${botUsername})` : '';

  if (status === 401 || desc.includes('unauthorized') || desc.includes('invalid token')) {
    return {
      message:
        'کلید دسترسی ربات نامعتبر است. لطفاً توکن را به‌طور کامل و دقیق از @BotFather کپی کرده و دوباره وارد کنید.',
      httpStatus: 400,
    };
  }
  if (status === 404 || desc === 'not found') {
    return {
      message: 'ربات تلگرام پیدا نشد. لطفاً صحت کلید دسترسی ربات را بررسی کنید.',
      httpStatus: 400,
    };
  }
  if (desc.includes('chat not found')) {
    return {
      message: `آیدی عددی پیدا نشد یا هنوز ربات را فعال نکرده‌اید. ابتدا در تلگرام وارد ربات خود${botRef} شوید، دکمه شروع (/start) را بزنید و دوباره تلاش کنید.`,
      httpStatus: 400,
    };
  }
  if (desc.includes("can't initiate conversation") || desc.includes('forbidden: bot can')) {
    return {
      message: `ربات اجازه شروع گفتگو را ندارد. ابتدا در تلگرام به ربات خود${botRef} دستور /start بفرستید و سپس دوباره دکمه ارسال را بزنید.`,
      httpStatus: 400,
    };
  }
  if (desc.includes('blocked by the user')) {
    return {
      message: `این ربات${botRef} در تلگرام شما مسدود شده است. ابتدا آن را از حالت مسدود خارج کرده، /start بزنید و دوباره تلاش کنید.`,
      httpStatus: 400,
    };
  }
  if (desc.includes('user is deactivated')) {
    return {
      message: 'حساب کاربری تلگرام مقصد غیرفعال است. لطفاً آیدی عددی دیگری وارد کنید.',
      httpStatus: 400,
    };
  }
  if (desc.includes('not enough rights') || desc.includes('have no rights') || desc.includes('administrator')) {
    return {
      message: 'ربات دسترسی لازم برای ارسال فایل در این گفتگو یا کانال را ندارد.',
      httpStatus: 400,
    };
  }
  if (desc.includes('chat_id is empty') || desc.includes('wrong type of the web page')) {
    return {
      message: 'آیدی عددی واردشده معتبر نیست. لطفاً فقط عدد آیدی تلگرام خود را وارد کنید.',
      httpStatus: 400,
    };
  }
  if (status === 413 || desc.includes('too large')) {
    return {
      message: 'حجم فایل زیپ از سقف مجاز ۵۰ مگابایت برای ربات‌های تلگرام بیشتر است.',
      httpStatus: 413,
    };
  }
  if (status === 429 || desc.includes('too many requests')) {
    return {
      message: 'تعداد درخواست‌ها به تلگرام بیش از حد مجاز بوده است. چند ثانیه صبر کنید و دوباره امتحان کنید.',
      httpStatus: 429,
    };
  }
  return {
    message: `تلگرام درخواست را نپذیرفت (کد ${fa(status || 400)}). لطفاً کلید ربات و آیدی عددی را بررسی کنید و مطمئن شوید ربات را استارت کرده‌اید.`,
    httpStatus: status >= 400 && status < 500 ? 400 : 502,
  };
}

function isTimeoutError(error: unknown): boolean {
  if (!(error instanceof Error)) return false;
  return error.name === 'TimeoutError' || error.name === 'AbortError';
}

async function callTelegramJson<T>(
  token: string,
  method: string,
  payload?: Record<string, string>,
  timeoutMs = 15_000,
): Promise<{ status: number; data: TelegramResponse<T> }> {
  const response = await fetch(`${TELEGRAM_API_ORIGIN}/bot${token}/${method}`, {
    method: payload ? 'POST' : 'GET',
    headers: payload ? { 'Content-Type': 'application/json' } : undefined,
    body: payload ? JSON.stringify(payload) : undefined,
    cache: 'no-store',
    signal: AbortSignal.timeout(timeoutMs),
  });
  const data = (await response.json().catch(() => ({}))) as TelegramResponse<T>;
  return { status: data.error_code || response.status, data };
}

export async function POST(request: NextRequest) {
  let body: Record<string, unknown>;
  try {
    const parsed = await request.json();
    if (!parsed || typeof parsed !== 'object') {
      return NextResponse.json({ error: 'اطلاعات ارسالی نامعتبر است.' }, { status: 400 });
    }
    body = parsed as Record<string, unknown>;
  } catch {
    return NextResponse.json({ error: 'فرمت درخواست نامعتبر است.' }, { status: 400 });
  }

  const action = body.action === 'test' ? 'test' : 'send';
  const token = cleanToken(body.token);
  const chatId = cleanChatId(body.chatId);

  if (!token) {
    return NextResponse.json(
      { error: 'لطفاً کلید دسترسی (توکن) ربات تلگرام را وارد کنید.' },
      { status: 400 },
    );
  }
  if (!TOKEN_PATTERN.test(token)) {
    return NextResponse.json(
      {
        error:
          'فرمت کلید دسترسی ربات درست نیست. توکن باید شبیه 123456789:ABCdef... باشد (دریافتی از @BotFather).',
      },
      { status: 400 },
    );
  }

  if (action === 'send' || chatId.length > 0) {
    if (!chatId) {
      return NextResponse.json(
        { error: 'لطفاً آیدی عددی تلگرام خود را وارد کنید.' },
        { status: 400 },
      );
    }
    if (!CHAT_ID_PATTERN.test(chatId)) {
      return NextResponse.json(
        {
          error:
            'آیدی عددی معتبر نیست. لطفاً فقط عدد آیدی تلگرام (مانند 123456789 یا آیدی منفی گروه/کانال) را بدون @ وارد کنید.',
        },
        { status: 400 },
      );
    }
  }

  try {
    // 1. Verify bot token before attempting to upload the archive.
    const me = await callTelegramJson<TelegramBotUser>(token, 'getMe');
    if (!me.data.ok || !me.data.result) {
      const mapped = translateTelegramError(
        me.status,
        sanitizeText(me.data.description || '', token),
      );
      return NextResponse.json({ error: mapped.message }, { status: mapped.httpStatus });
    }

    const botUsername = me.data.result.username || '';
    const botName = me.data.result.first_name || botUsername || 'ربات تلگرام';

    // 2. For connection test (or private chat preflight), verify chat reachability quickly.
    if (action === 'test') {
      if (chatId) {
        const chatCheck = await callTelegramJson(token, 'sendChatAction', {
          chat_id: chatId,
          action: 'typing',
        });
        if (!chatCheck.data.ok) {
          const desc = sanitizeText(chatCheck.data.description || '', token);
          const isChannelActionLimit =
            chatId.startsWith('-') && desc.toLowerCase().includes('chat action');
          if (!isChannelActionLimit) {
            const mapped = translateTelegramError(chatCheck.status, desc, botUsername);
            return NextResponse.json(
              { error: mapped.message, botName, botUsername },
              { status: mapped.httpStatus },
            );
          }
        }
      }
      return NextResponse.json({
        ok: true,
        action: 'test',
        botName,
        botUsername,
        chatVerified: Boolean(chatId),
      });
    }

    if (!chatId.startsWith('-')) {
      const preflight = await callTelegramJson(token, 'sendChatAction', {
        chat_id: chatId,
        action: 'upload_document',
      });
      if (!preflight.data.ok) {
        const desc = sanitizeText(preflight.data.description || '', token);
        const lower = desc.toLowerCase();
        if (
          lower.includes('chat not found') ||
          lower.includes('blocked by the user') ||
          lower.includes("can't initiate") ||
          lower.includes('user is deactivated') ||
          lower.includes('have no rights')
        ) {
          const mapped = translateTelegramError(preflight.status, desc, botUsername);
          return NextResponse.json(
            { error: mapped.message, botName, botUsername },
            { status: mapped.httpStatus },
          );
        }
      }
    }

    // 3. Load the project ZIP archive and send it via sendDocument.
    const archive = await resolveArchive();
    if (archive.size > TELEGRAM_MAX_DOCUMENT_BYTES) {
      return NextResponse.json(
        { error: 'حجم فایل زیپ از سقف مجاز ۵۰ مگابایت برای ربات‌های تلگرام بیشتر است.' },
        { status: 413 },
      );
    }

    const sizeLabel = formatPersianMegabytes(archive.size);
    const countLine = archive.fileCount ? ` | ${fa(archive.fileCount)} فایل` : '';
    const defaultCaption = [
      `سورس کامل پروژه جم استور (${ARCHIVE_FILENAME})`,
      'شامل فرانت‌اند، بک‌اند، پایگاه داده، آرشیو داده‌ها، تصاویر و راهنمای راه‌اندازی',
      `حجم: ${sizeLabel}${countLine}`,
    ].join('\n');

    const fileBuffer = await fs.readFile(archive.filePath);
    const form = new FormData();
    form.append('chat_id', chatId);
    form.append('caption', defaultCaption.slice(0, 1024));
    form.append(
      'document',
      new Blob([new Uint8Array(fileBuffer)], { type: 'application/zip' }),
      ARCHIVE_FILENAME,
    );

    const uploadResponse = await fetch(`${TELEGRAM_API_ORIGIN}/bot${token}/sendDocument`, {
      method: 'POST',
      body: form,
      cache: 'no-store',
      signal: AbortSignal.timeout(110_000),
    });

    const uploadData = (await uploadResponse
      .json()
      .catch(() => ({}))) as TelegramResponse<TelegramMessage>;

    if (!uploadData.ok || !uploadData.result) {
      const status = uploadData.error_code || uploadResponse.status;
      const desc = sanitizeText(uploadData.description || '', token);
      const mapped = translateTelegramError(status, desc, botUsername);
      return NextResponse.json(
        { error: mapped.message, botName, botUsername },
        { status: mapped.httpStatus },
      );
    }

    const sent = uploadData.result;
    const chat = sent.chat;
    const recipient =
      chat?.title ||
      [chat?.first_name, chat?.last_name].filter(Boolean).join(' ') ||
      (chat?.username ? `@${chat.username}` : chatId);

    return NextResponse.json({
      ok: true,
      action: 'send',
      botName,
      botUsername,
      recipient,
      messageId: sent.message_id ?? null,
      fileName: sent.document?.file_name || ARCHIVE_FILENAME,
      fileSize: sent.document?.file_size || archive.size,
      sizeLabel,
      fileCount: archive.fileCount,
      sentAt: sent.date ? new Date(sent.date * 1000).toISOString() : new Date().toISOString(),
    });
  } catch (error) {
    if (isTimeoutError(error)) {
      return NextResponse.json(
        { error: 'زمان اتصال یا ارسال فایل به تلگرام به پایان رسید. لطفاً دوباره تلاش کنید.' },
        { status: 504 },
      );
    }
    const safeReason = error instanceof Error ? error.name : 'UnknownError';
    console.error('Telegram archive send failed:', safeReason);
    return NextResponse.json(
      { error: 'ارتباط با سرور تلگرام برقرار نشد. لطفاً چند لحظه بعد دوباره تلاش کنید.' },
      { status: 502 },
    );
  }
}
