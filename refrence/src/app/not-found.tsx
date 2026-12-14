import { SearchX } from 'lucide-react';
import { Empty } from '@/components/ui';
export default function NotFound() {
  return (
    <div className="wrap inner-page">
      <Empty
        icon={<SearchX />}
        title="صفحه پیدا نشد"
        text="این نشانی معتبر نیست یا محتوای آن جابه‌جا شده است."
        href="/"
        action="بازگشت به خانه"
      />
    </div>
  );
}
