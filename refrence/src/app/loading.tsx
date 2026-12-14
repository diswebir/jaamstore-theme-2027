import { LoaderCircle } from 'lucide-react';
export default function Loading() {
  return (
    <div className="wrap inner-page lookup-state" role="status">
      <LoaderCircle className="spin" size={22} />
      در حال بارگذاری…
    </div>
  );
}
