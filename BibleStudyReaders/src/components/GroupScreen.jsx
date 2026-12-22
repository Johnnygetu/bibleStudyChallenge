import { Crown, Users } from "lucide-react";
import { ApiErrorMessage, Avatar, ProgressBar } from "@/components/ui";
import { useGroupContext } from "@/context/GroupContext";
import ayatLogo from "@/assets/ayat-logo.png";
import "./GroupScreen.css";

export function GroupScreen() {
  const { group, members, loading, error, reload } = useGroupContext();

  return (
    <div className="screen group-screen animate-fade-in">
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

      <header className="group-heading">
        <Users className="group-heading__icon" aria-hidden="true" />
        <div>
          <h1 className="group-heading__title">Your group</h1>
          <p className="group-heading__subtitle">
            Read alongside people on the same journey.
          </p>
        </div>
      </header>

      {error && (
        <ApiErrorMessage message={error} onRetry={reload} />
      )}

      {loading ? (
        <div className="group-state" role="status">Loading your group…</div>
      ) : error ? null : !group ? (
        <div className="group-state">
          <Users className="group-state__icon" aria-hidden="true" />
          <h2 className="group-state__title">You’re not in a group yet</h2>
          <p className="group-state__copy">
            When you’re assigned to a reading group, its members and progress will appear here.
          </p>
        </div>
      ) : members.length === 0 ? (
        <div className="group-state">
          <Users className="group-state__icon" aria-hidden="true" />
          <h2 className="group-state__title">{group.name}</h2>
          <p className="group-state__copy">There are no members in this group yet.</p>
        </div>
      ) : (
        <section className="group-roster" aria-label={`${group.name} members`}>
          <div className="group-roster__heading">
            <h2 className="group-roster__name">{group.name}</h2>
            <span className="group-roster__count">
              {members.length} {members.length === 1 ? "reader" : "readers"}
            </span>
          </div>

          <div className="group-roster__list">
            {members.map((member) => {
              return (
                <article
                  key={member.id}
                  className={`group-member${member.isLeader ? " group-member--leader" : ""}`}
                >
                  <Avatar
                    name={member.displayName}
                    size={member.isLeader ? 48 : 40}
                    ring={member.isLeader}
                  />
                  <div className="group-member__details">
                    <div className="group-member__identity">
                      <h3 className="group-member__name">
                        {member.displayName}
                        {member.isMe && (
                          <>
                            {" "}
                            <span className="group-member__you">You</span>
                          </>
                        )}
                      </h3>
                      {member.isLeader && (
                        <span className="group-member__leader">
                          <Crown size={13} fill="currentColor" aria-hidden="true" />
                          Leader
                        </span>
                      )}
                    </div>
                    {member.totalDays > 0 ? (
                      <ProgressBar
                        value={member.daysDone}
                        max={member.totalDays}
                        label="Reading plan"
                        showNumbers
                        size="sm"
                      />
                    ) : (
                      <p className="group-member__unavailable">
                        Reading plan progress unavailable
                      </p>
                    )}
                  </div>
                </article>
              );
            })}
          </div>
        </section>
      )}
    </div>
  );
}
