import { createContext, useCallback, useContext, useMemo, useState } from "react";
import { BookOpen, CalendarDays, Trophy, Users, MessageSquare } from "lucide-react";
import { useUserContext } from "@/context/UserContext";
import { canTestFeature } from "@/lib/canTestFeature";

// Owns the bottom-nav tab, so App and the screens stay free of state. Each tab
// carries its own select handler and active flag, which lets the nav button
// wire `onClick` and `className` straight to the tab object. Test pages are
// hidden from non-testers; Group also requires church membership.
export const NavigationContext = createContext(null);

export function NavigationProvider({ children }) {
  const [activeTab, setActiveTab] = useState("today");
  const { isChurchMember, user, telegramUser } = useUserContext();
  const hasTestAccess = canTestFeature(user?.chatId || telegramUser?.id);

  const navigate = useCallback((tab) => setActiveTab(tab), []);

  const tabs = useMemo(() => {
    const allTabs = [
      {
        id: "today",
        label: "Today",
        icon: BookOpen,
        isActive: activeTab === "today",
        onSelect: () => setActiveTab("today"),
      },
      {
        id: "week",
        label: "This Week",
        icon: CalendarDays,
        isActive: activeTab === "week",
        onSelect: () => setActiveTab("week"),
      },
      {
        id: "leaderboard",
        label: "Leaderboard",
        icon: Trophy,
        isActive: activeTab === "leaderboard",
        onSelect: () => setActiveTab("leaderboard"),
      },
      {
        id: "group",
        label: "Group",
        icon: Users,
        isActive: activeTab === "group",
        onSelect: () => setActiveTab("group"),
      },
      {
        id: "community",
        label: "Community",
        icon: MessageSquare,
        isActive: activeTab === "community",
        onSelect: () => setActiveTab("community"),
      },
    ];

    // A null church answer and non-members both keep the church-only tabs hidden.
    return allTabs.filter((tab) => {
      if (tab.id === "week") return hasTestAccess;
      if (tab.id === "group") return hasTestAccess && isChurchMember === true;
      if (tab.id === "leaderboard") return isChurchMember === true;
      return true;
    });
  }, [activeTab, hasTestAccess, isChurchMember]);

  const value = { activeTab, navigate, tabs };

  return <NavigationContext.Provider value={value}>{children}</NavigationContext.Provider>;
}

export function useNavigationContext() {
  const ctx = useContext(NavigationContext);
  if (!ctx) throw new Error("useNavigationContext must be used within NavigationProvider");
  return ctx;
}
