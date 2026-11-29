<?php

namespace Tests\Feature;

use App\Models\CareerCandidate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CareerApplicationSubmissionTest extends TestCase
{
  private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
    . "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
    . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n"
    . "trailer<</Root 1 0 R>>\n%%EOF\n";

  protected function setUp(): void
  {
    parent::setUp();

    Storage::fake('local');
    config([
      'career_security.antivirus.enabled' => false,
      'career_security.recaptcha.enabled' => false,
    ]);

    Schema::create('career_candidates', function (Blueprint $table) {
      $table->id();
      $table->string('job_id', 36)->nullable();
      $table->string('job_title')->nullable();
      $table->string('candidate_code', 700)->nullable()->unique();
      $table->string('full_name');
      $table->string('email');
      $table->string('phone')->nullable();
      $table->string('domicile')->nullable();
      $table->text('current_address')->nullable();
      $table->string('experience_range', 20)->nullable();
      $table->string('linkedin_url')->nullable();
      $table->string('portfolio_url')->nullable();
      $table->text('message')->nullable();
      $table->string('recruitment_stage')->default('screening_cv');
      $table->string('selection_status')->default('in_process');
      $table->text('stage_notes')->nullable();
      $table->boolean('is_talent_pool')->default(false);
      $table->text('talent_pool_notes')->nullable();
      $table->dateTime('processed_at')->nullable();
      $table->string('cv_path')->nullable();
      $table->string('cv_original_name')->nullable();
      $table->string('cv_mime')->nullable();
      $table->unsignedBigInteger('cv_size')->nullable();
      $table->string('ip_address')->nullable();
      $table->text('user_agent')->nullable();
      $table->timestamps();
    });
  }

  private function application(array $overrides = []): array
  {
    return array_merge([
      'full_name' => 'Budi Santoso',
      'email' => 'budi@example.com',
      'phone' => '0812-3456-7890',
      'domicile' => 'Karawang',
      'current_address' => 'Jl. Contoh No. 1, Karawang',
      'experience_range' => '1_to_2',
      'consent' => '1',
      'cv' => UploadedFile::fake()->createWithContent('cv.pdf', self::PDF),
    ], $overrides);
  }

  public function test_application_is_stored_when_antivirus_is_disabled(): void
  {
    $response = $this->post(route('career.apply.submit'), $this->application());

    $response->assertRedirect(route('career'));
    $response->assertSessionHasNoErrors();
    $candidate = CareerCandidate::query()->sole();
    $this->assertSame('Budi Santoso', $candidate->full_name);
    Storage::disk('local')->assertExists($candidate->cv_path);
  }

  public function test_missing_antivirus_scanner_rejects_with_a_clear_message_instead_of_crashing(): void
  {
    config([
      'career_security.antivirus.enabled' => true,
      'career_security.antivirus.fail_closed' => true,
      'career_security.antivirus.command' => 'definitely-not-an-installed-scanner',
    ]);

    $response = $this->from(route('career.apply'))->post(route('career.apply.submit'), $this->application());

    $response->assertRedirect(route('career.apply'));
    $response->assertSessionHasErrors(['cv' => __('website.career.apply.cv_scan_unavailable')]);
    $this->assertSame(0, CareerCandidate::query()->count());
  }

  public function test_recaptcha_is_not_required_when_only_the_secret_key_is_set(): void
  {
    config([
      'career_security.recaptcha.enabled' => true,
      'services.recaptcha.secret' => 'secret-only',
      'services.recaptcha.site_key' => '',
    ]);

    $response = $this->post(route('career.apply.submit'), $this->application());

    $response->assertRedirect(route('career'));
    $response->assertSessionHasNoErrors();
    $this->assertSame(1, CareerCandidate::query()->count());
  }

  public function test_rate_limited_applicant_is_sent_back_to_the_form_instead_of_an_error_page(): void
  {
    for ($i = 0; $i < 5; $i++) {
      $this->from(route('career.apply'))->post(route('career.apply.submit'), ['full_name' => '']);
    }

    $response = $this->from(route('career.apply'))->post(route('career.apply.submit'), $this->application());

    $response->assertRedirect(route('career.apply'));
    $response->assertSessionHasErrors(['form' => __('website.career.apply.too_many_attempts')]);
    $response->assertSessionHasInput('full_name', 'Budi Santoso');
    $this->assertSame(0, CareerCandidate::query()->count());
  }
}
