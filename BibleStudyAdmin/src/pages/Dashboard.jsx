import { Users, TrendingUp, HelpCircle, Flame, AlertTriangle, BookOpen, UsersRound, Pause, Play } from 'lucide-react';
import { Avatar, Skeleton, ReaderSkeletonList, ErrorState } from '@/components/ui';
import { useDashboardContext } from '@/context/DashboardContext';

export default function Dashboard({ onNavigate }) {
  const {
    stats,
    currentWeek,
    totalWeeks,
    plan,
    pauseSaving,
    pauseError,
    setPlanPaused,
    recentReaders,
    loading,
    error,
    reload,
  } = useDashboardContext();

  if (error) {
    return (
      <div className="page">
        <ErrorState message={error} onRetry={reload} />
      </div>
    );
  }

  if (loading || !stats) {
    return (
      <div className="page stack-lg" aria-hidden="true">
        {/* Week banner */}
        <Skeleton className="sk-banner" />

        {/* Stat cards */}
        <div className="grid-2">
          <Skeleton className="sk-stat-wide" />
          <Skeleton className="sk-stat" />
          <Skeleton className="sk-stat" />
        </div>

        {/* On track vs falling behind */}
        <div className="grid-2">
          <Skeleton className="sk-mini" />
          <Skeleton className="sk-mini" />
        </div>

        {/* Recent readers */}
        <div>
          <div className="sk-line sk-heading" />
          <ReaderSkeletonList count={3} />
        </div>
      </div>
    );
  }

  const cards = [
    { label: 'Total Readers', value: stats.totalReaders, icon: Users, tab: 'readers' },
    { label: 'Quiz Questions', value: stats.totalQuestions, icon: HelpCircle, tab: 'quizzes' },
    { label: 'Groups', value: stats.totalGroups, icon: UsersRound, tab: 'groups' },
  ];

  return (
    <div className="page stack-lg fade-in">
      {/* Week banner */}
      <div className="card-primary week-banner">
        <div className="week-blob week-blob-top" />
        <div className="week-blob week-blob-bottom" />
        <div className="week-content">
          <p className="week-eyebrow">Current Week</p>
          <div className="week-heading">
            <span className="week-number serif">Week {currentWeek}</span>
            <span className="week-total">of {totalWeeks}</span>
          </div>
          <div className="week-progress">
            <div className="week-track">
              <div
                className="week-fill"
                style={{ width: `${(currentWeek / totalWeeks) * 100}%` }}
              />
            </div>
            <span className="week-pct">
              {Math.round((currentWeek / totalWeeks) * 100)}%
            </span>
          </div>
        </div>
      </div>

      {plan && (
        <section className={`plan-pause${plan.paused ? ' is-paused' : ''}`} aria-label="Reading plan pause">
          <div className="plan-pause-icon" aria-hidden="true">
            {plan.paused ? <Pause className="icon-20" /> : <Play className="icon-20" />}
          </div>
          <div className="plan-pause-copy" aria-live="polite" aria-atomic="true">
            <h2 className="plan-pause-title">
              {plan.paused ? 'Reading plan paused' : 'Reading plan active'}
            </h2>
            <p className="plan-pause-detail">
              {plan.paused
                ? `Paused since ${new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(`${plan.pause_start_date}T00:00:00Z`))} · ${plan.pause_days} ${plan.pause_days === 1 ? 'day' : 'days'}`
                : 'Daily readings are moving forward for everyone.'}
            </p>
            {pauseError && (
              <p className="plan-pause-error" role="alert" aria-live="polite">
                {pauseError}
              </p>
            )}
          </div>
          <button
            type="button"
            className="plan-pause-action"
            aria-pressed={plan.paused}
            aria-busy={pauseSaving}
            disabled={pauseSaving}
            onClick={() => setPlanPaused(!plan.paused)}
          >
            {pauseSaving ? 'Saving…' : plan.paused ? 'Resume plan' : 'Pause plan'}
          </button>
        </section>
      )}

      {/* Stat cards */}
      <div className="grid-2">
        {cards.map((card, idx) => {
          const Icon = card.icon;
          const isFirst = idx === 0;
          return (
            <button
              key={card.label}
              onClick={() => onNavigate?.(card.tab)}
              className={`card card-pad card-hover stat-card${isFirst ? ' stat-card-wide' : ''}`}
            >
              <Icon className={`icon-32 stat-icon${isFirst ? ' stat-icon-below' : ''}`} strokeWidth={2.2} />
              <div>
                <p className="stat-value">{card.value}</p>
                <p className="stat-label">{card.label}</p>
              </div>
            </button>
          );
        })}
      </div>

      {/* On track vs falling behind */}
      <div className="grid-2">
        <button onClick={() => onNavigate?.('progress')} className="card card-pad card-hover mini-card">
          <TrendingUp className="icon-24 mini-icon" />
          <div>
            <p className="mini-value">{stats.onTrack}</p>
            <p className="mini-label">On Track</p>
          </div>
        </button>
        <button onClick={() => onNavigate?.('progress')} className="card card-pad card-hover mini-card">
          <AlertTriangle className="icon-24 mini-icon" />
          <div>
            <p className="mini-value">{stats.fallingBehind}</p>
            <p className="mini-label">Falling Behind</p>
          </div>
        </button>
      </div>

      {/* Recent readers */}
      {recentReaders.length > 0 && (
        <div>
          <h2 className="section-title">Recently Joined Readers</h2>
          <div className="card divided">
            {recentReaders.map((reader) => (
              <div key={reader.id} className="row">
                <Avatar name={reader.name} size={40} />
                <div className="row-main">
                  <p className="row-title truncate">{reader.name}</p>
                  <p className="row-sub truncate">{reader.phone || 'No phone'}</p>
                </div>
                {reader.current_streak > 0 && (
                  <span className="pill pill-ember">
                    <Flame className="icon-12" />
                    {reader.current_streak}
                  </span>
                )}
              </div>
            ))}
          </div>
        </div>
      )}

      {stats.totalReaders === 0 && (
        <div className="empty-block">
          <div className="empty-circle">
            <BookOpen className="icon-32 empty-glyph" />
          </div>
          <p className="empty-title">No readers yet</p>
          <p className="empty-sub">Readers will appear here once they sign up via the bot</p>
        </div>
      )}
    </div>
  );
}
