import type { Metadata } from 'next';
import { TelegramSender } from '@/components/telegram-sender';
import { getPrebuiltArchiveInfo } from '@/lib/archive';

export const dynamic = 'force-dynamic';

export const metadata: Metadata = {
  title: 'ارسال فایل زیپ به تلگرام',
  description:
    'ارسال سریع فایل زیپ کامل پروژه جم استور شامل فرانت‌اند، بک‌اند، پایگاه داده، داده‌ها و تصاویر از طریق ربات تلگرام.',
};

export default function TelegramPage() {
  const archive = getPrebuiltArchiveInfo();
  return <TelegramSender archive={archive} />;
}
