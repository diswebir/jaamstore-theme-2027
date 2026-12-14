import { HomePage } from '@/components/home';
import { picks, selectProducts } from '@/lib/source-catalog';

export default function Page() {
  return (
    <HomePage
      products={picks}
      accessories={selectProducts([29524, 30617, 29516, 20909, 14619, 29777, 18105, 9493, 29527, 29787])}
    />
  );
}
