'use client';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { useEffect, useRef, useState, type FormEvent, type KeyboardEvent, type PointerEvent } from 'react';
import {
  ArrowLeft,
  ArrowUpLeft,
  ArrowRightLeft,
  ChevronDown,
  ChevronLeft,
  CornerDownLeft,
  Heart,
  Headset,
  Home,
  LayoutGrid,
  ListFilter,
  Menu,
  Search,
  ShoppingBag,
  ShoppingCart,
  TrendingUp,
  UserRound,
  X,
} from 'lucide-react';
import {
  categories,
  categoryLink,
  fa,
  matchesSearch,
  productLink,
  support,
  supportLabel,
} from '@/lib/catalog';
import { menuGroups, shortcuts, helpLinks, type MenuGroup } from '@/lib/navigation';
import { useStore } from './store-context';
import { LookupItem, LookupState, Modal, useLookup } from './ui';

export function Brand() {
  return (
    <Link href="/" className="brand" aria-label="جم استور، صفحه اصلی">
      <svg width="52" height="47" viewBox="0 0 54 48" fill="none" aria-hidden="true">
        <path
          fill="#FFD510"
          d="M13.5 3H41c1.2 0 2 .45 2.6 1.3l8.3 11.3a3 3 0 0 1-.1 3.65L29 45a2.7 2.7 0 0 1-4.1-.03L2.3 19.28a3 3 0 0 1-.12-3.66L10.7 4.3C11.3 3.5 12.3 3 13.5 3Z"
        />
        <path d="M4.2 18H18l9 26-22.8-26Zm45.8 0H36l-9 26 23-26Z" fill="#FFB800" />
        <path d="m12.8 3 5.4 14.2L27 3l9 14.2L41.7 3H12.8Z" fill="#FFE971" />
        <path
          d="m3.8 16.8 46.6.1M12.4 3.2l5.3 13.6 9.3 27 9.6-27 5.2-13.6M17.7 16.8 27 3l9.6 13.8"
          stroke="white"
          strokeWidth="1.7"
          strokeLinejoin="round"
        />
      </svg>
      <strong>جم استور</strong>
    </Link>
  );
}

export function SearchBar({ onOpen }: { onOpen: () => void }) {
  const [q, setQ] = useState('');
  const [open, setOpen] = useState(false);
  const router = useRouter();
  const input = useRef<HTMLInputElement>(null),
    box = useRef<HTMLDivElement>(null);
  const query = q.trim();
  const result = useLookup(query, open && !!query, '', 5);
  const cats = query ? categories.filter((c) => matchesSearch(c.name, query)).slice(0, 3) : [];
  const href = query ? `/shop?q=${encodeURIComponent(query)}` : '/shop';
  function go(e: FormEvent) {
    e.preventDefault();
    setOpen(false);
    input.current?.blur();
    router.push(href);
  }
  useEffect(() => {
    const handle = (e: globalThis.KeyboardEvent) => {
      if (
        e.key === '/' &&
        !document.querySelector('dialog[open]') &&
        !(e.target as HTMLElement)?.closest('input,textarea,select,[contenteditable]')
      ) {
        e.preventDefault();
        input.current?.focus();
      }
      if (e.key === 'Escape' && open) {
        setOpen(false);
        input.current?.blur();
      }
    };
    const close = (e: Event) => {
      if (!box.current?.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('keydown', handle);
    document.addEventListener('pointerdown', close);
    document.addEventListener('focusin', close);
    return () => {
      document.removeEventListener('keydown', handle);
      document.removeEventListener('pointerdown', close);
      document.removeEventListener('focusin', close);
    };
  }, [open]);
  function keys(e: KeyboardEvent) {
    if (!open || !['ArrowDown', 'ArrowUp'].includes(e.key)) return;
    const targets = [
      input.current,
      ...Array.from(box.current?.querySelectorAll<HTMLAnchorElement>('.search-panel a') || []),
    ];
    const from = targets.findIndex((el) => el === document.activeElement);
    e.preventDefault();
    targets[(from + (e.key === 'ArrowDown' ? 1 : -1) + targets.length) % targets.length]?.focus();
  }
  return (
    <div ref={box} className={`header-search ${open ? 'is-open' : ''}`} onKeyDown={keys}>
      <form className="search-field" onSubmit={go} role="search">
        <button className="search-submit" type="submit" aria-label="جستجو">
          <Search size={22} />
        </button>
        <input
          ref={input}
          value={q}
          autoComplete="off"
          maxLength={100}
          onChange={(e) => {
            setQ(e.target.value);
            setOpen(true);
          }}
          onFocus={() => {
            onOpen();
            setOpen(true);
          }}
          onClick={() => setOpen(true)}
          aria-expanded={open}
          aria-controls={open ? 'search-results' : undefined}
          aria-haspopup="dialog"
          role="combobox"
          aria-label="جستجو در فروشگاه"
          placeholder="جستجو در محصولات، برندها و دسته‌بندی‌ها…"
        />
        {open ? (
          <button
            className="icon-button"
            type="button"
            onClick={() => {
              if (q) {
                setQ('');
                input.current?.focus();
              } else {
                setOpen(false);
                input.current?.blur();
              }
            }}
            aria-label={q ? 'پاک کردن جستجو' : 'بستن جستجو'}
          >
            <X size={18} />
          </button>
        ) : (
          <kbd>/</kbd>
        )}
      </form>
      {open && (
        <div
          className="search-panel"
          role="dialog"
          aria-label="پیشنهادهای جستجو"
          id="search-results"
          onClick={(e) => {
            if ((e.target as HTMLElement).closest('a')) setOpen(false);
          }}
        >
          {!query ? (
            <>
              <h3>
                <TrendingUp size={19} /> جستجوهای پیشنهادی
              </h3>
              <div className="search-pills">
                {['آیفون ۱۷', 'سامسونگ A56', 'ردمی نوت', 'مک‌بوک ایر', 'ایرپاد'].map((s) => (
                  <Link key={s} href={`/shop?q=${encodeURIComponent(s)}`}>
                    {s}
                    <ArrowUpLeft size={15} />
                  </Link>
                ))}
              </div>
              <Link className="search-all" href="/shop">
                همه محصولات فروشگاه
                <ArrowLeft size={17} />
              </Link>
            </>
          ) : (
            <>
              {!!cats.length && (
                <div className="search-pills">
                  {cats.map((c) => (
                    <Link href={categoryLink(c.slug)} key={c.slug}>
                      {c.name}
                      <ChevronLeft size={15} />
                    </Link>
                  ))}
                </div>
              )}
              <LookupState result={result} />
              {!result.loading &&
                result.products.map((p) => (
                  <Link key={p.id} href={productLink(p)} className="lookup-item">
                    <LookupItem product={p} />
                  </Link>
                ))}
              <Link href={href} className="search-all">
                مشاهده همه نتایج {!result.loading && `(${fa(result.total)})`}
                <CornerDownLeft size={17} />
              </Link>
            </>
          )}
        </div>
      )}
    </div>
  );
}

function GroupLinks({ group }: { group: MenuGroup }) {
  return (
    <div className="menu-cols">
      {group.columns.map((c) => (
        <div key={c.title} className="menu-column">
          <h3>{c.title}</h3>
          {c.links.map(([label, href]) => (
            <Link key={href} href={href} prefetch={false}>
              {label}
              {[
                '/product-category/ramm',
                '/product-category/guard',
                '/product-category/used-xiaomi',
              ].includes(href) && <small>بدون محصول</small>}
            </Link>
          ))}
        </div>
      ))}
    </div>
  );
}
function Promo({ group }: { group: MenuGroup }) {
  const { href, label, image, title } = group.feature;
  return (
    <Link className={`menu-promo promo-${group.id}`} href={href}>
      <span>{label}</span>
      <b>{title}</b>
      <img src={`/store/${image}.webp`} alt="" />
      <span>
        مشاهده {group.id === 'journal' ? 'مقاله' : 'مدل‌ها'}
        <ArrowLeft size={16} />
      </span>
    </Link>
  );
}

export function Header() {
  const [drawer, setDrawer] = useState(false);
  const [expanded, setExpanded] = useState('');
  const [trigger, setTrigger] = useState('');
  const [section, setSection] = useState('phones');
  const nav = useRef<HTMLElement>(null),
    pending = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  const locked = useRef(false);
  const lastButton = useRef<HTMLButtonElement | null>(null);
  const { cart, compare, favorites } = useStore();
  const cartCount = cart.reduce((n, i) => n + i.quantity, 0);
  const path = usePathname();
  const group = menuGroups.find((g) => g.id === section) || menuGroups[0];
  const cancel = () => clearTimeout(pending.current);
  function close() {
    cancel();
    locked.current = false;
    setTrigger('');
  }
  function reveal(id: string, button: HTMLButtonElement, pin: boolean) {
    cancel();
    lastButton.current = button;
    locked.current = pin;
    setTrigger(id);
    setSection(id === 'all' ? 'phones' : id);
    if (document.activeElement?.closest('.header-search')) (document.activeElement as HTMLElement).blur();
  }
  function enter(e: PointerEvent<HTMLButtonElement>, id: string) {
    cancel();
    if (e.pointerType !== 'mouse' || id === trigger || document.activeElement?.closest('.header-search'))
      return;
    const target = e.currentTarget;
    pending.current = setTimeout(() => reveal(id, target, false), trigger ? 115 : 165);
  }
  function leave(e: PointerEvent) {
    cancel();
    if (e.pointerType === 'mouse' && !locked.current) pending.current = setTimeout(close, 220);
  }
  useEffect(() => {
    const click = (e: Event) => {
      if (!nav.current?.contains(e.target as Node)) close();
    };
    const escape = (e: globalThis.KeyboardEvent) => {
      if (e.key === 'Escape' && trigger) {
        close();
        lastButton.current?.focus();
      }
    };
    const resize = () => {
      if (innerWidth < 960) close();
      else setDrawer(false);
    };
    const scroll = () => {
      if (trigger && nav.current && nav.current.getBoundingClientRect().bottom < 16 && !nav.current.querySelector('.mega-menu:focus-within')) close();
    };
    document.addEventListener('pointerdown', click);
    document.addEventListener('focusin', click);
    document.addEventListener('keydown', escape);
    window.addEventListener('resize', resize);
    window.addEventListener('scroll', scroll, { passive: true });
    return () => {
      cancel();
      document.removeEventListener('pointerdown', click);
      document.removeEventListener('focusin', click);
      document.removeEventListener('keydown', escape);
      window.removeEventListener('resize', resize);
      window.removeEventListener('scroll', scroll);
    };
  }, [trigger]);
  function openDrawer() {
    setExpanded('');
    setDrawer(true);
  }
  const navButton = (id: string, text: string) => (
    <button
      className={`nav-choice ${id === 'all' ? 'category-trigger' : ''}`}
      onPointerEnter={(e) => enter(e, id)}
      onPointerLeave={cancel}
      aria-expanded={trigger === id}
      aria-controls={trigger === id ? 'mega-menu' : undefined}
      onClick={(e) => {
        if (locked.current && trigger === id) {
          close();
          return;
        }
        reveal(id, e.currentTarget, true);
      }}
      onKeyDown={(e) => {
        if (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          reveal(id, e.currentTarget, true);
          requestAnimationFrame(() =>
            nav.current?.querySelector<HTMLElement>('.mega-rail .chosen')?.focus(),
          );
        }
      }}
    >
      {id === 'all' && <Menu size={20} strokeWidth={2.2} />}
      {text}
      <ChevronDown size={15} />
    </button>
  );
  return (
    <>
      {trigger && <div className="mega-shade" aria-hidden="true" />}
      <header className="site-header">
        <div className="wrap masthead">
          <button className="icon-button mobile-menu-button" onClick={openDrawer} aria-label="باز کردن منو">
            <Menu size={25} />
          </button>
          <Brand />
          <SearchBar onOpen={close} />
          <div className="header-actions">
            <Link href="/my_account" className="account-link">
              <UserRound size={21} />
              حساب کاربری
            </Link>
            <span className="action-divider" />
            <Link
              href="/wishlist"
              aria-label="علاقه‌مندی‌ها"
              title="علاقه‌مندی‌ها"
              className="icon-button counter-link"
            >
              <Heart size={24} />
              {favorites.length > 0 && <i>{fa(favorites.length)}</i>}
            </Link>
            <Link href="/cart" aria-label="سبد خرید" title="سبد خرید" className="icon-button counter-link">
              <ShoppingCart size={24} />
              <i>{fa(cartCount)}</i>
            </Link>
          </div>
        </div>
        <nav
          className="desktop-nav"
          aria-label="منوی اصلی"
          ref={nav}
          onPointerLeave={leave}
          onPointerEnter={cancel}
          onClick={(e) => {
            if ((e.target as HTMLElement).closest('a')) close();
          }}
        >
          <div className="wrap nav-inner">
            <div className="nav-row">
              {navButton('all', 'دسته‌بندی کالاها')}
              <Link
                href="/shop"
                className="store-nav"
                onPointerEnter={() => {
                  if (!locked.current) close();
                }}
              >
                فروشگاه
              </Link>
              {navButton('phones', 'گوشی موبایل')}
              {navButton('gear', 'لوازم جانبی')}
              {navButton('used', 'گوشی کارکرده')}
              <Link
                className="price-nav"
                href="/daily-price"
                onPointerEnter={() => {
                  if (!locked.current) close();
                }}
              >
                لیست قیمت
              </Link>
              <Link
                href="/compare"
                className="compare-nav"
                onPointerEnter={() => {
                  if (!locked.current) close();
                }}
              >
                <ArrowRightLeft size={18} />
                مقایسه محصولات{!!compare.length && <i>{fa(compare.length)}</i>}
              </Link>
              {navButton('journal', 'مجله جم')}
            </div>
            <a dir="rtl" className="support" href={`tel:${support}`}>
              <span>مشاوره خرید</span>
              <b dir="ltr">{supportLabel}</b>
              <Headset size={22} />
            </a>
            {trigger && (
              <div className="mega-container" onPointerEnter={cancel}>
                <div
                  id="mega-menu"
                  className="mega-menu"
                  role="region"
                  aria-label="دسته‌بندی فروشگاه"
                  onKeyDown={(event) => {
                    const target = event.target as HTMLElement;
                    if (event.key === 'ArrowLeft' && target.closest('.mega-rail')) {
                      event.preventDefault();
                      event.currentTarget.querySelector<HTMLElement>('.mega-heading a')?.focus();
                    } else if (event.key === 'ArrowRight' && target.closest('.mega-content')) {
                      event.preventDefault();
                      event.currentTarget.querySelector<HTMLElement>('.mega-rail .chosen')?.focus();
                    }
                  }}
                >
                  <div className="mega-rail">
                    {menuGroups.map(({ id, title, icon: Icon }) => (
                      <button
                        key={id}
                        className={id === group.id ? 'chosen' : ''}
                        aria-pressed={id === group.id}
                        onPointerEnter={(e) => {
                          cancel();
                          if (e.pointerType === 'mouse')
                            pending.current = setTimeout(() => setSection(id), 140);
                        }}
                        onPointerLeave={cancel}
                        onClick={() => {
                          cancel();
                          locked.current = true;
                          setSection(id);
                        }}
                        onKeyDown={(e) => {
                          if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                            const next =
                              e.key === 'ArrowDown'
                                ? e.currentTarget.nextElementSibling
                                : e.currentTarget.previousElementSibling;
                            if (next instanceof HTMLButtonElement) {
                              e.preventDefault();
                              next.focus();
                              next.click();
                            }
                          }
                        }}
                      >
                        <Icon size={20} />
                        {title}
                        <ChevronLeft size={15} />
                      </button>
                    ))}
                    <Link href="/categories">
                      <LayoutGrid size={17} />
                      همه دسته‌بندی‌ها
                    </Link>
                  </div>
                  <div className="mega-content" key={group.id}>
                    <div className="mega-heading">
                      <Link href={group.href}>
                        {
                          (
                            {
                              phones: 'همه گوشی‌های موبایل',
                              gear: 'همه لوازم جانبی',
                              used: 'همه گوشی‌های کارکرده',
                              mac: 'همه مک‌بوک‌ها',
                              journal: 'همه مقاله‌ها',
                            } as Record<string, string>
                          )[group.id]
                        }
                        <ArrowLeft size={17} />
                      </Link>
                      <button className="icon-button" aria-label="بستن منو" onClick={close}>
                        <X size={19} />
                      </button>
                    </div>
                    <div className="mega-groups">
                      <GroupLinks group={group} />
                      <Promo group={group} />
                    </div>
                  </div>
                </div>
              </div>
            )}
          </div>
        </nav>
      </header>
      {drawer && (
        <Modal title="منوی جم استور" className="phone-drawer" onClose={() => setDrawer(false)}>
          <div
            className="drawer-body"
            onClick={(e) => {
              if ((e.target as HTMLElement).closest('a')) setDrawer(false);
            }}
          >
            <div className="drawer-shortcuts">
              {shortcuts.map(([label, href], i) => {
                const Icon = [ShoppingBag, LayoutGrid, ListFilter, ArrowRightLeft][i];
                return (
                  <Link key={href} href={href}>
                    <Icon size={17} />
                    {label}
                  </Link>
                );
              })}
            </div>
            <h3>دسته‌بندی کالاها</h3>
            {menuGroups.map((g) => (
              <div key={g.id} className="drawer-group">
                <button
                  onClick={() => setExpanded(expanded === g.id ? '' : g.id)}
                  aria-expanded={expanded === g.id}
                >
                  <g.icon size={21} />
                  {g.title}
                  <ChevronDown size={18} />
                </button>
                {expanded === g.id && (
                  <div className="drawer-child">
                    <Link href={g.href}>
                      {g.id === 'journal' ? 'تمام مقالات' : 'همه محصولات این دسته'}
                      <ArrowLeft size={16} />
                    </Link>
                    <GroupLinks group={g} />
                  </div>
                )}
              </div>
            ))}
            <h3>خدمات مشتریان</h3>
            {helpLinks.map(([label, href]) => (
              <Link className="drawer-info" href={href} key={href}>
                {label}
                <ChevronLeft size={16} />
              </Link>
            ))}
            <a className="drawer-call" href={`tel:${support}`}>
              <Headset size={19} /> مشاوره خرید <b dir="ltr">{supportLabel}</b>
            </a>
          </div>
        </Modal>
      )}
      <nav className="mobile-bottom" aria-label="دسترسی سریع">
        <Link href="/" aria-current={path === '/' ? 'page' : undefined}>
          <Home />
          خانه
        </Link>
        <button
          onClick={openDrawer}
          aria-label="دسته‌بندی کالاها"
          aria-current={path.includes('product-category') || path.startsWith('/shop') ? 'page' : undefined}
        >
          <LayoutGrid />
          دسته‌بندی
        </button>
        <Link href="/compare" aria-current={path === '/compare' ? 'page' : undefined}>
          <span>
            <ArrowRightLeft />
            {!!compare.length && <i>{fa(compare.length)}</i>}
          </span>
          مقایسه
        </Link>
        <Link href="/cart" aria-current={path === '/cart' || path === '/checkout' ? 'page' : undefined}>
          <span>
            <ShoppingCart />
            {!!cartCount && <i>{fa(cartCount)}</i>}
          </span>
          سبد خرید
        </Link>
        <Link href="/my_account" aria-current={path.includes('my_') ? 'page' : undefined}>
          <UserRound />
          حساب من
        </Link>
      </nav>
    </>
  );
}
