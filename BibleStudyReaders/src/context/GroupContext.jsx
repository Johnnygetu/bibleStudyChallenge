import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { useGeneralContext } from "@/context/GeneralContext";
import { useUserContext } from "@/context/UserContext";
import { getApiErrorMessage, readJsonResponse } from "@/lib/api";

export const GroupContext = createContext(null);

export function GroupProvider({ children }) {
  const { apiUrl } = useGeneralContext();
  const { user } = useUserContext();
  const [group, setGroup] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    let cancelled = false;

    async function loadGroup() {
      if (!user?.id) {
        setGroup(null);
        setError(null);
        setLoading(false);
        return;
      }

      setLoading(true);
      setError(null);
      try {
        if (!apiUrl) {
          throw new Error(getApiErrorMessage(null, apiUrl));
        }

        const response = await fetch(`${apiUrl}/readers/${user.id}/group`, {
          headers: { Accept: "application/json" },
        });
        const data = await readJsonResponse(response, "Your group");
        if (data !== null && !Array.isArray(data?.readers)) {
          throw new Error("The server returned an invalid group response.");
        }

        if (!cancelled) setGroup(data);
      } catch (err) {
        if (!cancelled) {
          setGroup(null);
          setError(getApiErrorMessage(err, apiUrl));
        }
      } finally {
        if (!cancelled) setLoading(false);
      }
    }

    loadGroup();
    return () => {
      cancelled = true;
    };
  }, [apiUrl, user?.id, reloadKey]);

  const members = useMemo(
    () =>
      [...(group?.readers ?? [])]
        .sort((a, b) => {
          const leaderOrder =
            Number(Boolean(b.pivot?.is_leader)) - Number(Boolean(a.pivot?.is_leader));
          if (leaderOrder !== 0) return leaderOrder;
          return (a.name || "").localeCompare(b.name || "");
        })
        .map((member) => ({
          ...member,
          displayName: member.name?.trim() || "A reader",
          isLeader: Boolean(member.pivot?.is_leader),
          isMe: member.id === user?.id,
          totalDays: Number(member.total_days) || 0,
          daysDone: Number(member.days_done) || 0,
        })),
    [group, user?.id]
  );

  const reload = useCallback(() => setReloadKey((key) => key + 1), []);

  return (
    <GroupContext.Provider value={{ group, members, loading, error, reload }}>
      {children}
    </GroupContext.Provider>
  );
}

export function useGroupContext() {
  const context = useContext(GroupContext);
  if (!context) throw new Error("useGroupContext must be used within GroupProvider");
  return context;
}
