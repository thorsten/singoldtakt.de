import { ThemeToggle } from '../../theme/ThemeToggle';

export function Header() {
  return (
    <header className="bg-hero pt-[env(safe-area-inset-top)] text-white">
      <div className="container-page flex items-center justify-between gap-4 py-4">
        <a href="/" className="inline-flex min-h-11 items-center font-display text-xl font-semibold tracking-tight">
          Singoldtakt
        </a>
        <ThemeToggle />
      </div>
    </header>
  );
}
