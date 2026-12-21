<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\Badge;
use App\Models\Certificate;
use App\Models\QuizAttempt;
use App\Models\Streak;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class GamificationService
{
    private const STREAK_TYPE = 'learning';

    private const TIMEZONE = 'Asia/Jakarta';

    private const QUIZ_MASTER_QUIZZES = 10;

    /** Call when a learner completes something. Runs after the caller's transaction and never fails it. */
    public static function learned(int $userId, ?CarbonInterface $at = null): void
    {
        self::afterCommit($userId, function (User $user) use ($at) {
            self::recordLearning($user, $at);
            self::evaluateBadges($user);
        });
    }

    /** Call when a badge may be due without a learning activity, such as a new certificate. */
    public static function badgesChanged(int $userId): void
    {
        self::afterCommit($userId, self::evaluateBadges(...));
    }

    /** Count the calendar day of $at (default: now). An activity older than the last one changes nothing. */
    public static function recordLearning(User $user, ?CarbonInterface $at = null): Streak
    {
        // A device clock may run a few minutes ahead: never count tomorrow.
        $day = self::day($at?->isPast() ? $at : now());

        return DB::transaction(function () use ($user, $day) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $streak = Streak::firstOrNew(['user_id' => $user->id, 'type' => self::STREAK_TYPE]);
            $last = $streak->exists ? $streak->last_activity_date->toDateString() : null;
            if ($last !== null && $day->toDateString() <= $last) {
                return $streak;
            }
            $streak->current_streak = $last === $day->subDay()->toDateString() ? $streak->current_streak + 1 : 1;
            $streak->last_activity_date = $day->toDateString();
            $streak->save();

            return $streak;
        });
    }

    /** @return array{current_streak: int, last_activity_date: string|null, active_today: bool} */
    public static function streak(User $user): array
    {
        $streak = $user->streaks()->where('type', self::STREAK_TYPE)->first();
        $last = $streak?->last_activity_date->toDateString();
        $today = self::day(now());

        return [
            'current_streak' => $last !== null && $last >= $today->subDay()->toDateString() ? $streak->current_streak : 0,
            'last_activity_date' => $last,
            'active_today' => $last === $today->toDateString(),
        ];
    }

    /**
     * Streaks that end tonight unless their owner still learns something today.
     *
     * @return Builder<Streak>
     */
    public static function endingTonight(): Builder
    {
        return Streak::where('type', self::STREAK_TYPE)->where('current_streak', '>', 0)
            ->whereDate('last_activity_date', self::day(now())->subDay()->toDateString())->whereHas('user');
    }

    public static function evaluateBadges(User $user): void
    {
        DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            foreach (self::dueBadges($user) as $badge) {
                Achievement::create(['user_id' => $user->id, 'badge_id' => $badge->id, 'unlocked_at' => now()]);
            }
        });
    }

    /**
     * Badges the user has earned according to the database but does not hold yet.
     *
     * @return Collection<int, Badge>
     */
    public static function dueBadges(User $user): Collection
    {
        return Badge::whereDoesntHave('achievements', fn ($q) => $q->where('user_id', $user->id))->get()
            ->filter(fn (Badge $badge) => match ($badge->code) {
                'lesson_complete' => self::hasCompletedMaterial($user),
                'quiz_master' => self::hasPassedEnoughQuizzes($user),
                'streak_7' => $user->streaks()->where('type', self::STREAK_TYPE)->where('current_streak', '>=', 7)->exists(),
                'certified' => Certificate::where('user_id', $user->id)->where('type', 'course_completion')
                    ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'valid'))->exists(),
                default => false,
            });
    }

    private static function hasCompletedMaterial(User $user): bool
    {
        return DB::table('lms_reading_progress')->where('user_id', $user->id)->whereNotNull('completed_at')->exists()
            || DB::table('lms_playback_progress')->where('user_id', $user->id)->whereNotNull('completed_at')->exists();
    }

    private static function hasPassedEnoughQuizzes(User $user): bool
    {
        $attempts = QuizAttempt::where('user_id', $user->id)->where('grade_status', 'published')->whereIn('status', ['submitted', 'expired']);
        if ((clone $attempts)->where('is_passed', true)->distinct()->count('quiz_id') < self::QUIZ_MASTER_QUIZZES) {
            return false;
        }

        // The quiz's own grading policy decides whether it is passed, as in the curriculum.
        return $attempts->get()->groupBy(['quiz_id', 'source_hash'])
            ->filter(fn ($sources) => $sources->contains(fn ($group) => app(QuizOutcomeService::class)->summarize($group)['passed']))
            ->count() >= self::QUIZ_MASTER_QUIZZES;
    }

    private static function day(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->startOfDay();
    }

    /** @param Closure(User): void $work */
    private static function afterCommit(int $userId, Closure $work): void
    {
        DB::afterCommit(function () use ($userId, $work) {
            try {
                $work(User::findOrFail($userId));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
