<?php

namespace Tests\Feature;

use App\Models\IdCard;
use App\Models\Student;
use App\Models\StudentPhoto;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentTest extends TestCase
{
    use RefreshDatabase;

    private function teacher(string $mobile = '94771234567'): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        // Approved tutor with a finished profile
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();

        // Cards the super admin made for this teacher
        foreach (['SA-1001', 'SA-1002', 'SA-1003'] as $i => $number) {
            $card = new IdCard(['number' => $number, 'sequence' => $i + 1]);
            $card->tenant_id = $tenant->id;
            $card->save();
        }

        return User::create(['tenant_id' => $tenant->id, 'mobile' => $mobile, 'name' => 'Saman'])->fresh();
    }

    /** The phone's quick form */
    private function quick(array $override = []): array
    {
        return array_merge([
            'card_number' => 'sa-1001',
            'initial_name' => 'S. Perera',
            'gender' => 'Male',
            'grade' => '11',
            'guardian_mobile' => '0771234567',
        ], $override);
    }

    private function pngBase64(int $width = 900, int $height = 600): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is not installed');
        }

        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 54, 195, 215));
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }

    public function test_the_phone_quick_form_adds_a_student(): void
    {
        Sanctum::actingAs($this->teacher());

        $this->postJson('/api/v1/students', $this->quick())
            ->assertCreated()
            ->assertJsonPath('data.card_number', 'SA-1001')
            ->assertJsonPath('data.initial_name', 'S. Perera')
            ->assertJsonPath('data.gender', 'male')
            ->assertJsonPath('data.grade', '11')
            ->assertJsonPath('data.guardian_mobile', '94771234567')
            ->assertJsonPath('data.has_photo', false);
    }

    public function test_the_required_fields_and_the_mobile_are_checked(): void
    {
        Sanctum::actingAs($this->teacher());

        $this->postJson('/api/v1/students', [])->assertStatus(422)
            ->assertJsonValidationErrors(['card_number', 'initial_name', 'gender', 'guardian_mobile']);

        $this->postJson('/api/v1/students', $this->quick(['guardian_mobile' => '12345', 'gender' => 'x']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['guardian_mobile', 'gender']);
    }

    public function test_one_card_one_student_per_teacher(): void
    {
        Sanctum::actingAs($this->teacher());
        $this->postJson('/api/v1/students', $this->quick())->assertCreated();

        $this->postJson('/api/v1/students', $this->quick(['card_number' => ' SA-1001 ', 'initial_name' => 'K. Silva']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('card_number');

        // Another teacher can use the same card number
        Sanctum::actingAs($this->teacher('94779999999'));
        $this->postJson('/api/v1/students', $this->quick())->assertCreated();
    }

    public function test_the_same_phone_request_twice_makes_one_student(): void
    {
        Sanctum::actingAs($this->teacher());
        $uuid = (string) Str::uuid();

        $this->postJson('/api/v1/students', $this->quick(['client_uuid' => $uuid]))->assertCreated();
        $this->postJson('/api/v1/students', $this->quick(['client_uuid' => $uuid]))->assertOk();

        $this->assertSame(1, Student::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_the_photo_is_kept_small_in_the_database(): void
    {
        Sanctum::actingAs($this->teacher());

        $id = $this->postJson('/api/v1/students', $this->quick(['photo' => $this->pngBase64()]))
            ->assertCreated()
            ->assertJsonPath('data.has_photo', true)
            ->json('data.id');

        $photo = StudentPhoto::query()->withoutGlobalScope('tenant')->firstOrFail();
        $this->assertSame('image/jpeg', $photo->mime);

        $size = getimagesizefromstring(base64_decode($photo->makeVisible('data')->data));
        $this->assertSame(480, max($size[0], $size[1]));

        $this->get("/api/v1/students/{$id}/photo")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_a_bad_photo_is_refused(): void
    {
        Sanctum::actingAs($this->teacher());

        $this->postJson('/api/v1/students', $this->quick(['photo' => base64_encode('not an image')]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo');

        $this->assertSame(0, Student::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_find_by_card_search_and_edit(): void
    {
        Sanctum::actingAs($this->teacher());
        $id = $this->postJson('/api/v1/students', $this->quick())->json('data.id');
        $this->postJson('/api/v1/students', $this->quick(['card_number' => 'SA-1002', 'initial_name' => 'K. Silva', 'guardian_mobile' => '0711111111']));

        // QR scan: Nexora Tutor cards hold JSON; any other QR is not our card
        $this->getJson('/api/v1/students/card/'.urlencode('{"std_ID":"SA-1001"}'))->assertNotFound();
        $this->getJson('/api/v1/students/card/'.urlencode('{"name":"nexora_tutor","qr_code":"sa-1001"}'))
            ->assertOk()
            ->assertJsonPath('data.id', $id);

        $this->getJson('/api/v1/students?search=silva')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/students?search=0711111111')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/students')->assertJsonCount(2, 'data');

        // Edit: every detail except the card (that is Replace card)
        $edit = $this->quick(['school' => 'Royal College']);
        unset($edit['card_number']);
        $this->putJson("/api/v1/students/{$id}", $edit)
            ->assertOk()
            ->assertJsonPath('data.school', 'Royal College')
            ->assertJsonPath('data.card_number', 'SA-1001');

        $this->putJson("/api/v1/students/{$id}", $this->quick())
            ->assertStatus(422)
            ->assertJsonValidationErrors('card_number');
    }

    public function test_only_this_teachers_free_cards_are_accepted(): void
    {
        Sanctum::actingAs($this->teacher());

        $this->postJson('/api/v1/students', $this->quick(['card_number' => 'XYZ-9']))
            ->assertStatus(422)
            ->assertJsonPath('errors.card_number.0', 'This is not one of your cards. Check the number or scan the card again.');

        $this->postJson('/api/v1/students', $this->quick())->assertCreated();
        $this->assertSame(1, IdCard::query()->withoutGlobalScope('tenant')->whereNotNull('student_id')->count());
    }

    public function test_replace_a_lost_card(): void
    {
        Sanctum::actingAs($this->teacher());
        $id = $this->postJson('/api/v1/students', $this->quick())->json('data.id');

        $this->postJson("/api/v1/students/{$id}/replace-card", ['card_number' => 'sa-1002'])
            ->assertOk()
            ->assertJsonPath('data.card_number', 'SA-1002');

        // The new card finds the student, the lost one is disabled for good
        $this->getJson('/api/v1/students/card/SA-1002')->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson('/api/v1/students/card/SA-1001')->assertNotFound();
        $this->postJson('/api/v1/students', $this->quick(['card_number' => 'SA-1001']))
            ->assertStatus(422)
            ->assertJsonPath('errors.card_number.0', 'This card was replaced and cannot be used again.');

        // A card given to someone else cannot be used
        $other = $this->postJson('/api/v1/students', $this->quick(['card_number' => 'SA-1003', 'initial_name' => 'K. Silva']))->json('data.id');
        $this->postJson("/api/v1/students/{$other}/replace-card", ['card_number' => 'SA-1002'])
            ->assertStatus(422);
    }

    public function test_another_teachers_student_is_hidden(): void
    {
        Sanctum::actingAs($this->teacher());
        $id = $this->postJson('/api/v1/students', $this->quick())->json('data.id');

        Sanctum::actingAs($this->teacher('94779999999'));
        $this->getJson("/api/v1/students/{$id}")->assertNotFound();
        $this->getJson('/api/v1/students/card/SA-1001')->assertNotFound();
        $this->getJson('/api/v1/students')->assertJsonCount(0, 'data');
    }

    public function test_web_form_with_every_detail_and_a_photo_upload(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is not installed');
        }

        $this->withoutVite();
        $this->actingAs($this->teacher());

        $this->get('/students/create')->assertOk()->assertSee('Save student');

        $response = $this->post('/students', $this->quick([
            'full_name' => 'Sandun Perera',
            'birthday' => '2010-05-04',
            'school' => 'Royal College',
            'whatsapp_mobile' => '0712223334',
            'guardian_name' => 'Nimal Perera',
            'photo' => UploadedFile::fake()->image('me.jpg', 1200, 1600),
        ]));

        $student = Student::query()->withoutGlobalScope('tenant')->firstOrFail();
        // Stays on New student; the popup opens for the saved student
        $response->assertRedirect('/students/create')->assertSessionHas('saved_student', $student->id);
        $this->get('/students/create')->assertOk()->assertSee('S. Perera (SA-1001) saved');

        $this->assertSame('94712223334', $student->whatsapp_mobile);
        $this->assertNotNull($student->photo_updated_at);

        $this->get("/students/{$student->id}")->assertOk()->assertSee('Sandun Perera')->assertSee('Nimal Perera');
        $this->get('/students?search=sandun')->assertOk()->assertSee('S. Perera');
        $this->get("/students/{$student->id}/photo")->assertOk();
    }
}
