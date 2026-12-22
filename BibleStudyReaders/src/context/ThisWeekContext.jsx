import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { useDateOverride } from "@/context/DateOverrideContext";
import { useGeneralContext } from "@/context/GeneralContext";
import { useReadingContext } from "@/context/ReadingContext";
import { useUserContext } from "@/context/UserContext";
import { getApiErrorMessage, readJsonResponse } from "@/lib/api";

const DAY_MS = 24 * 60 * 60 * 1000;

function localDateKey(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${year}-${month}-${day}`;
}

function dateKeyTimestamp(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value ?? "");
  if (!match) return null;
  const timestamp = Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
  return new Date(timestamp).toISOString().slice(0, 10) === value ? timestamp : null;
}

function isValidSchedule(schedule) {
  return (
    Array.isArray(schedule) &&
    schedule.every(
      (day) =>
        Number.isInteger(day.day) &&
        Array.isArray(day.chapters) &&
        day.chapters.every(
          (chapter) =>
            typeof chapter.book === "string" &&
            Number.isInteger(chapter.chapter_number)
        )
    )
  );
}

function isValidPauseRanges(pauseRanges) {
  return (
    pauseRanges === undefined ||
    (Array.isArray(pauseRanges) &&
      pauseRanges.every(
        (range) =>
          dateKeyTimestamp(range?.start_date) !== null &&
          (range.end_date === null || dateKeyTimestamp(range.end_date) !== null)
      ))
  );
}

const weekdayFormatter = new Intl.DateTimeFormat("en-US", {
  weekday: "long",
  timeZone: "UTC",
});
const dateFormatter = new Intl.DateTimeFormat("en-US", {
  month: "short",
  day: "numeric",
  timeZone: "UTC",
});
const rangeFormatter = new Intl.DateTimeFormat("en-US", {
  month: "long",
  day: "numeric",
  timeZone: "UTC",
});

export const ThisWeekContext = createContext(null);

export function ThisWeekProvider({ children }) {
  const { apiUrl } = useGeneralContext();
  const { buildUrl } = useDateOverride();
  const { user } = useUserContext();
  const {
    apiMetadata,
    isLoading: readingsLoading,
    error: readingsError,
    reload: reloadReadings,
  } = useReadingContext();
  const [schedule, setSchedule] = useState([]);
  const [pauseRanges, setPauseRanges] = useState([]);
  const [scheduleLoading, setScheduleLoading] = useState(true);
  const [scheduleError, setScheduleError] = useState(null);
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    let cancelled = false;

    async function loadSchedule() {
      if (!user?.id) {
        setSchedule([]);
        setPauseRanges([]);
        setScheduleError(null);
        setScheduleLoading(false);
        return;
      }

      setScheduleLoading(true);
      setScheduleError(null);
      try {
        if (!apiUrl) {
          throw new Error(getApiErrorMessage(null, apiUrl));
        }

        const response = await fetch(buildUrl(`${apiUrl}/plans/1/schedule`), {
          headers: { Accept: "application/json" },
        });
        const data = await readJsonResponse(response, "This week's reading");
        if (!isValidSchedule(data?.schedule)) {
          throw new Error("The server returned an invalid reading schedule.");
        }
        if (!isValidPauseRanges(data?.pause_ranges)) {
          throw new Error("The server returned invalid reading plan pause dates.");
        }

        if (!cancelled) {
          setSchedule(data.schedule);
          setPauseRanges(data.pause_ranges ?? []);
        }
      } catch (err) {
        if (!cancelled) {
          setSchedule([]);
          setPauseRanges([]);
          setScheduleError(getApiErrorMessage(err, apiUrl));
        }
      } finally {
        if (!cancelled) setScheduleLoading(false);
      }
    }

    loadSchedule();
    return () => {
      cancelled = true;
    };
  }, [apiUrl, buildUrl, user?.id, reloadKey]);

  const weekDays = useMemo(() => {
    if (!apiMetadata?.starting_day) return null;

    const startTimestamp = dateKeyTimestamp(apiMetadata.starting_day);
    const todayKey = localDateKey(new Date());
    const todayTimestamp = dateKeyTimestamp(todayKey);
    if (startTimestamp === null || todayTimestamp === null) return null;

    const daysSinceMonday = (new Date(todayTimestamp).getUTCDay() + 6) % 7;
    const mondayTimestamp = todayTimestamp - daysSinceMonday * DAY_MS;

    return Array.from({ length: 7 }, (_, index) => {
      const timestamp = mondayTimestamp + index * DAY_MS;
      const dateKey = new Date(timestamp).toISOString().slice(0, 10);
      const pausedDays = pauseRanges.reduce((total, range) => {
        const pauseStart = dateKeyTimestamp(range.start_date);
        const pauseEnd = range.end_date ? dateKeyTimestamp(range.end_date) : timestamp;
        if (pauseStart === null || pauseEnd === null) return total;

        const overlapStart = Math.max(startTimestamp, pauseStart);
        const overlapEnd = Math.min(timestamp, pauseEnd);
        return overlapEnd < overlapStart
          ? total
          : total + Math.floor((overlapEnd - overlapStart) / DAY_MS) + 1;
      }, 0);
      const planDay = Math.floor((timestamp - startTimestamp) / DAY_MS) + 1 - pausedDays;
      const isPauseDay = pauseRanges.some((range) => {
        const pauseStart = dateKeyTimestamp(range.start_date);
        const pauseEnd = range.end_date ? dateKeyTimestamp(range.end_date) : timestamp;
        return pauseStart !== null && pauseEnd !== null
          && timestamp >= pauseStart && timestamp <= pauseEnd;
      });
      const scheduledDay = schedule.find((day) => Number(day.day) === planDay);
      const date = new Date(timestamp);

      return {
        dateKey,
        weekday: weekdayFormatter.format(date),
        calendarDate: dateFormatter.format(date),
        isToday: dateKey === todayKey,
        readings: isPauseDay
          ? []
          : scheduledDay?.chapters.map(
            (chapter) => `${chapter.book} ${chapter.chapter_number}`
          ) ?? [],
        note: isPauseDay
          ? "The reading plan is paused"
          : planDay < 1
            ? "Before the reading plan begins"
            : planDay > schedule.length
              ? "The reading plan is complete"
              : "No reading scheduled",
      };
    });
  }, [apiMetadata?.starting_day, pauseRanges, schedule]);

  const weekRange = useMemo(() => {
    if (!weekDays) return "";
    const start = new Date(`${weekDays[0].dateKey}T00:00:00Z`);
    const end = new Date(`${weekDays[6].dateKey}T00:00:00Z`);
    return `${rangeFormatter.format(start)} – ${rangeFormatter.format(end)}`;
  }, [weekDays]);

  const reloadSchedule = useCallback(() => setReloadKey((key) => key + 1), []);

  const value = {
    schedule,
    scheduleLoading,
    scheduleError,
    reloadSchedule,
    readingsLoading,
    readingsError,
    reloadReadings,
    weekDays,
    weekRange,
  };

  return <ThisWeekContext.Provider value={value}>{children}</ThisWeekContext.Provider>;
}

export function useThisWeekContext() {
  const context = useContext(ThisWeekContext);
  if (!context) throw new Error("useThisWeekContext must be used within ThisWeekProvider");
  return context;
}
