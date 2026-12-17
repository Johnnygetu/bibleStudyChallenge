import { useEffect, useState } from 'react';
import { LayoutDashboard, Users, UsersRound, TrendingUp, HelpCircle, Trophy, ShieldAlert } from 'lucide-react';
import ayatLogo from '@/assets/ayat-logo.png';
import { canTestFeature } from '@/lib/canTestFeature';
import Dashboard from '@/pages/Dashboard.jsx';
import Readers from '@/pages/Readers.jsx';
import Groups from '@/pages/Groups.jsx';
import Progress from '@/pages/Progress.jsx';
import Quizzes from '@/pages/Quizzes.jsx';
import Leaderboard from '@/pages/Leaderboard.jsx';
import Posts from '@/pages/Posts.jsx';
import Notifications from '@/pages/Notifications.jsx';
import AppProviders from '@/context/AppProviders';

const tabs = [
  { id: 'dashboard', label: 'Home', icon: LayoutDashboard },
  { id: 'readers', label: 'Readers', icon: Users },
  { id: 'groups', label: 'Groups', icon: UsersRound },
  { id: 'progress', label: 'Progress', icon: TrendingUp },
  { id: 'quizzes', label: 'Quizzes', icon: HelpCircle },
  { id: 'leaderboard', label: 'Ranks', icon: Trophy },
];

export default function App() {
  const [telegramId, setTelegramId] = useState(null);
  const [identityReady, setIdentityReady] = useState(false);
  const [activeTab, setActiveTab] = useState('dashboard');

  useEffect(() => {
    const startedAt = Date.now();
    const timer = window.setInterval(() => {
      const id = window.Telegram?.WebApp?.initDataUnsafe?.user?.id;
      if (id != null || Date.now() - startedAt >= 3000) {
        setTelegramId(id ?? null);
        setIdentityReady(true);
        window.clearInterval(timer);
      }
    }, 50);

    return () => window.clearInterval(timer);
  }, []);

  if (!identityReady) {
    return (
      <main className="access-state" role="status">
        <p className="access-message">Checking Telegram access…</p>
      </main>
    );
  }

  if (!canTestFeature(telegramId)) {
    return (
      <main className="access-state" aria-labelledby="access-title">
        <div className="access-content">
          <div className="access-brand">
            <div
              className="brand-logo"
              style={{
                WebkitMaskImage: `url(${ayatLogo})`,
                WebkitMaskSize: 'contain',
                WebkitMaskRepeat: 'no-repeat',
                WebkitMaskPosition: 'center',
                maskImage: `url(${ayatLogo})`,
                maskSize: 'contain',
                maskRepeat: 'no-repeat',
                maskPosition: 'center',
              }}
              aria-hidden="true"
            />
            <div>
              <p className="brand-title">Ayat Mekane Eyesus</p>
              <p className="brand-sub">Admin Panel</p>
            </div>
          </div>
          <div className="access-symbol" aria-hidden="true">
            <ShieldAlert size={28} strokeWidth={1.8} />
          </div>
          <h1 id="access-title" className="access-title">Something went wrong</h1>
          <p className="access-message" role="status">
            Please try again later.
          </p>
        </div>
      </main>
    );
  }

  return (
    <AppProviders>
      <div className="app-shell">
        {/* Header */}
        <header className="app-header">
          <div className="app-header-inner">
            <div className="brand">
              <div
                className="brand-logo"
                style={{
                  WebkitMaskImage: `url(${ayatLogo})`,
                  WebkitMaskSize: 'contain',
                  WebkitMaskRepeat: 'no-repeat',
                  WebkitMaskPosition: 'center',
                  maskImage: `url(${ayatLogo})`,
                  maskSize: 'contain',
                  maskRepeat: 'no-repeat',
                  maskPosition: 'center'
                }}
              />
              <div>
                <h1 className="brand-title">Ayat Mekane Eyesus</h1>
                <p className="brand-sub">Admin Panel</p>
              </div>
            </div>
          </div>
        </header>

        {/* Content */}
        <main className="app-main">
          {activeTab === 'dashboard' && <Dashboard onNavigate={setActiveTab} />}
          {activeTab === 'readers' && <Readers />}
          {activeTab === 'groups' && <Groups />}
          {activeTab === 'progress' && <Progress />}
          {activeTab === 'quizzes' && <Quizzes />}
          {activeTab === 'leaderboard' && <Leaderboard />}
          {activeTab === 'posts' && <Posts onNavigate={setActiveTab} />}
          {activeTab === 'notifications' && <Notifications onNavigate={setActiveTab} />}
        </main>

        {/* Bottom Navigation */}
        <nav className="app-nav">
          <div className="app-nav-inner">
            {tabs.map((tab) => {
              const Icon = tab.icon;
              const active = activeTab === tab.id;
              return (
                <button
                  key={tab.id}
                  onClick={() => setActiveTab(tab.id)}
                  className={active ? 'nav-tab active' : 'nav-tab'}
                >
                  <Icon
                    className="nav-icon"
                    strokeWidth={active ? 2.4 : 2}
                  />
                  <span className="nav-label">
                    {tab.label}
                  </span>
                </button>
              );
            })}
          </div>
        </nav>
      </div>
    </AppProviders>
  );
}
