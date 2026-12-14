import type { Metadata } from 'next';
import type { ReactNode } from 'react';
import '@fontsource/vazirmatn/400.css';
import '@fontsource/vazirmatn/500.css';
import '@fontsource/vazirmatn/600.css';
import '@fontsource/vazirmatn/700.css';
import '@fontsource/vazirmatn/800.css';
import '@fontsource/vazirmatn/900.css';
import './globals.css';
import { StoreProvider } from '@/components/store-context';
import { SiteShell } from '@/components/site-shell';
import { getPrebuiltArchiveSizeLabel } from '@/lib/archive';

export const metadata: Metadata = {
  title: { default: 'جم استور | فروشگاه موبایل و لوازم جانبی', template: '%s | جم استور' },
  description:
    'فروشگاه آنلاین و حضوری تلفن همراه در اصفهان، جستجو و مقایسه گوشی موبایل، مک‌بوک و لوازم جانبی در جم استور.',
};
export default function RootLayout({ children }: { children: ReactNode }) {
  const archiveSizeLabel = getPrebuiltArchiveSizeLabel();
  return (
    <html lang="fa" dir="rtl">
      <body>
        <StoreProvider>
          <SiteShell archiveSizeLabel={archiveSizeLabel}>{children}</SiteShell>
        </StoreProvider>
      </body>
    </html>
  );
}
