import { CalendarDays } from "lucide-react";
import { ApiErrorMessage } from "@/components/ui";
import { useThisWeekContext } from "@/context/ThisWeekContext";
import ayatLogo from "@/assets/ayat-logo.png";
import "./ThisWeekScreen.css";

export function ThisWeekScreen() {
  const {
    schedule,
    scheduleLoading,
    scheduleError,
    reloadSchedule,
    readingsLoading,
    readingsError,
    reloadReadings,
    weekDays,
    weekRange,
  } = useThisWeekContext();

  return (
    <div className="screen week-screen animate-fade-in">
      <div className="brand">
        <div className="brand__row">
          <div
            className="brand__logo"
            style={{
              WebkitMaskImage: `url(${ayatLogo})`,
              WebkitMaskSize: "contain",
              WebkitMaskRepeat: "no-repeat",
              WebkitMaskPosition: "center",
              maskImage: `url(${ayatLogo})`,
              maskSize: "contain",
              maskRepeat: "no-repeat",
              maskPosition: "center",
            }}
          />
          <div>
            <h2 className="brand__name">Ayat Mekane Eyesus</h2>
            <p className="brand__tagline">Bible Challenge</p>
          </div>
        </div>
      </div>

      <header className="week-heading">
        <CalendarDays className="week-heading__icon" aria-hidden="true" />
        <div>
          <h1 className="week-heading__title">This week’s reading</h1>
          {weekRange && <p className="week-heading__range">{weekRange}</p>}
        </div>
      </header>

      {scheduleError && (
        <ApiErrorMessage message={scheduleError} onRetry={reloadSchedule} />
      )}
      {readingsError && (
        <ApiErrorMessage message={readingsError} onRetry={reloadReadings} />
      )}

      {scheduleLoading || readingsLoading ? (
        <div className="week-state" role="status">Loading this week’s reading…</div>
      ) : scheduleError || readingsError ? null : schedule.length === 0 ? (
        <div className="week-state">
          <p className="week-state__title">No reading plan is available yet</p>
          <p className="week-state__copy">
            The week’s readings will appear here once a plan is set.
          </p>
        </div>
      ) : !weekDays ? (
        <ApiErrorMessage
          message="The server did not provide a valid start date for the reading plan."
          onRetry={reloadReadings}
        />
      ) : (
        <section className="week-list" aria-label="Monday to Sunday readings">
          {weekDays.map((day) => (
            <article
              key={day.dateKey}
              className={`week-day${day.isToday ? " week-day--today" : ""}`}
            >
              <div className="week-day__date">
                <h2 className="week-day__name">{day.weekday}</h2>
                <p className="week-day__calendar-date">{day.calendarDate}</p>
                {day.isToday && <span className="week-day__today">Today</span>}
              </div>
              <p
                className={`week-day__reading${day.readings.length ? "" : " week-day__reading--note"}`}
              >
                {day.readings.length ? day.readings.join(", ") : day.note}
              </p>
            </article>
          ))}
        </section>
      )}
    </div>
  );
}
