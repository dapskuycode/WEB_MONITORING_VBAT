<?php

namespace Tests\Feature\WhiteBox;

use App\Models\Course;
use App\Models\Entitlement;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\LmsAssignment;
use App\Models\LmsAssignmentSubmission;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Str;

/** One published class per call, with a module and a text material that is not required, so nothing is locked by default. */
trait BuildsLms
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    private function instructor(): User
    {
        return User::factory()->create(['role' => 'instructor']);
    }

    private function student(string $package = 'android'): User
    {
        $user = User::factory()->create();
        Entitlement::create(['user_id' => $user->id, 'package_type' => $package, 'status' => 'active', 'starts_at' => now()->subDay()]);

        return $user;
    }

    /** @param array<string, mixed> $attributes */
    private function material(?User $instructor = null, array $attributes = []): LearningMaterial
    {
        $course = Course::factory()->create(['instructor_id' => $instructor?->id]);
        $lesson = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'published', 'sort_order' => 0]);

        return LearningMaterial::factory()->create(['lesson_id' => $lesson->id, 'material_type' => 'text_content', 'content_text' => 'Isi bacaan.',
            'youtube_url' => null, 'youtube_video_id' => null, 'pdf_path' => null, 'external_url' => null, 'sort_order' => 0, 'is_required' => false, ...$attributes]);
    }

    /** @param array<string, mixed> $attributes */
    private function quiz(LearningMaterial $material, array $attributes = []): Quiz
    {
        $quiz = Quiz::create(['learning_material_id' => $material->id, 'title' => 'Kuis', 'is_active' => true, 'max_attempts' => 0, ...$attributes]);
        $quiz->questions()->create(['question_text' => 'Pilih A', 'options' => [['label' => 'A', 'value' => 'a'], ['label' => 'B', 'value' => 'b']], 'correct_answer' => 'a', 'points' => 10]);

        return $quiz;
    }

    /** @param array<string, mixed> $attributes */
    private function attempt(Quiz $quiz, User $student, array $attributes = []): QuizAttempt
    {
        $question = $quiz->questions()->first();

        return QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'status' => 'submitted', 'request_id' => (string) Str::uuid(), 'source_hash' => 'h',
            'snapshot' => ['title' => $quiz->title, 'passing_score' => 70, 'max_attempts' => 0, 'time_limit_minutes' => null, 'grading_mode' => 'manual', 'grading_policy' => 'highest',
                'questions' => [['id' => $question->id, 'question_type' => 'mcq', 'question_text' => 'Pilih A', 'options' => $question->options, 'correct_answer' => 'a', 'points' => 10]]],
            'version' => 1, 'answers' => [$question->id => 'a'], 'started_at' => now(), 'submitted_at' => now(), 'grade_status' => 'pending_review', 'grade_version' => 0, ...$attributes]);
    }

    /** @param array<string, mixed> $attributes */
    private function assignment(LearningMaterial $material, array $attributes = []): LmsAssignment
    {
        return LmsAssignment::create(['course_id' => $material->lesson->course_id, 'lesson_id' => $material->lesson_id, 'code' => 'ASG-'.Str::upper(Str::random(8)),
            'title' => 'Tugas', 'instructions' => 'Kerjakan.', 'status' => 'published', 'max_score' => 100, 'passing_score' => 70, 'weight' => 1, 'published_at' => now(), ...$attributes]);
    }

    /** @param array<string, mixed> $attributes */
    private function submission(LmsAssignment $assignment, User $student, array $attributes = []): LmsAssignmentSubmission
    {
        return LmsAssignmentSubmission::create(['assignment_id' => $assignment->id, 'user_id' => $student->id, 'version' => 1, 'receipt_code' => 'SUB-'.Str::upper(Str::random(8)),
            'request_id' => (string) Str::uuid(), 'payload_hash' => 'h', 'text_body' => 'Jawaban', 'files_snapshot' => [],
            'assignment_snapshot' => ['title' => $assignment->title, 'max_score' => (float) $assignment->max_score, 'passing_score' => (float) $assignment->passing_score, 'rubric' => $assignment->rubric],
            'status' => 'submitted', 'grade_status' => 'pending_review', 'grade_version' => 0, 'submitted_at' => now(), ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function keyed(array $input = []): array
    {
        return ['request_id' => (string) Str::uuid(), ...$input];
    }
}
