import { TodayScreen } from "./components/TodayScreen.jsx";
import { ThisWeekScreen } from "./components/ThisWeekScreen.jsx";
import { LeaderboardScreen } from "./components/LeaderboardScreen.jsx";
import { GroupScreen } from "./components/GroupScreen.jsx";
import { CommunityScreen } from "./components/CommunityScreen.jsx";
import {
  NavigationProvider,
  useNavigationContext,
} from "./context/NavigationContext.jsx";
import { GeneralProvider } from "./context/GeneralContext.jsx";
import { UserProvider, useUserContext } from "./context/UserContext.jsx";
import { DateOverrideProvider } from "./context/DateOverrideContext.jsx";
import { LeaderboardProvider } from "./context/LeaderboardContext.jsx";
import { PostsProvider } from "./context/PostsContext.jsx";
import { ReadingProvider } from "./context/ReadingContext.jsx";
import { QuizProvider } from "./context/QuizContext.jsx";
import { GroupProvider } from "./context/GroupContext.jsx";
import { ThisWeekProvider } from "./context/ThisWeekContext.jsx";
import { RegistrationModal } from "./components/RegistrationModal.jsx";
import { ChurchMembershipModal } from "./components/ChurchMembershipModal.jsx";
import { canTestFeature } from "./lib/canTestFeature.js";
// The processing-date test bar is disabled for now — the app uses today's
// real date only. Re-enable by restoring this import and the <TestDateBar />
// render below.
// import { TestDateBar } from "./components/TestDateBar.jsx";
import "./components/App.css";

function AppContent() {
  // First open: no registered user yet -> show the registration modal.
  const {
    isRegistered,
    notice,
    dismissNotice,
    isChurchMember,
    submitChurchMembership,
    user,
    telegramUser,
  } = useUserContext();
  const { activeTab, tabs } = useNavigationContext();
  const hasTestAccess = canTestFeature(user?.chatId || telegramUser?.id);

  // Ask the church question only while the reader has not answered it: a null
  // is_church_member means unanswered, true/false means they already chose.
  const needsChurchAnswer = isRegistered && isChurchMember == null;

  return (
    <div className="app-shell">
      {notice && (
        <div className="app-notice" role="status">
          <span>{notice}</span>
          <button
            type="button"
            className="app-notice__close"
            onClick={dismissNotice}
            aria-label="Dismiss">
            ×
          </button>
        </div>
      )}
      {!isRegistered && <RegistrationModal />}
      {needsChurchAnswer && (
        <ChurchMembershipModal onAnswer={submitChurchMembership} />
      )}
      <main className="app-main">
        {activeTab === "today" && <TodayScreen />}
        {activeTab === "week" &&
          (hasTestAccess ? (
            <ThisWeekProvider>
              <ThisWeekScreen />
            </ThisWeekProvider>
          ) : (
            <TodayScreen />
          ))}
        {/* Church members alone see the leaderboard; a null or false answer
            falls back to the Today screen. */}
        {activeTab === "leaderboard" &&
          (isChurchMember === true ? <LeaderboardScreen /> : <TodayScreen />)}
        {activeTab === "group" &&
          (hasTestAccess && isChurchMember === true ? (
            <GroupProvider>
              <GroupScreen />
            </GroupProvider>
          ) : (
            <TodayScreen />
          ))}
        {activeTab === "community" && <CommunityScreen />}
      </main>

      {/* <TestDateBar /> */}

      <nav className="bottom-nav">
        <div className="bottom-nav__inner">
          {tabs.map((tab) => (
            <button
              key={tab.id}
              onClick={tab.onSelect}
              className={`bottom-nav__btn${tab.isActive ? " bottom-nav__btn--active" : ""}`}>
              <tab.icon
                className="bottom-nav__icon"
                fill={tab.isActive ? "currentColor" : "none"}
              />
              <span className="bottom-nav__label">{tab.label}</span>
            </button>
          ))}
        </div>
      </nav>
    </div>
  );
}

// Provider order matters: each provider consumes the ones above it.
function App() {
  return (
    <DateOverrideProvider>
      <GeneralProvider>
        <UserProvider>
          <NavigationProvider>
            <LeaderboardProvider>
              <PostsProvider>
                <ReadingProvider>
                  <QuizProvider>
                    <AppContent />
                  </QuizProvider>
                </ReadingProvider>
              </PostsProvider>
            </LeaderboardProvider>
          </NavigationProvider>
        </UserProvider>
      </GeneralProvider>
    </DateOverrideProvider>
  );
}

export default App;
