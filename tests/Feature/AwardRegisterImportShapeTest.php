<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use App\Support\AwardImporter;
use App\Support\ModuleRowImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Жуух, өргөмжлөлийн бүртгэл янз бүрийн хэлбэрээр хөтлөгдсөн:
 * Excel-д хоёр хуудас, Word-д овог нэр нэг баганад, нэгтгэсэн нүд.
 */
class AwardRegisterImportShapeTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{name: string, label: string}> */
    private function fields(): array
    {
        return [
            ['name' => 'surname', 'label' => 'Овог'],
            ['name' => 'position_years', 'label' => 'Тухайн албан тушаалд ажилласан жил'],
        ];
    }

    public function test_a_header_that_is_worded_differently_still_matches(): void
    {
        $headers = ['Овог', 'Тухайн ажил, албан тушаалд ажилласан хугацаа /жилээр/'];

        $mapping = app(ModuleRowImporter::class)->guessMapping($headers, $this->fields());

        $this->assertSame(0, $mapping['surname']);
        $this->assertSame(1, $mapping['position_years']);
    }

    public function test_an_unrelated_header_is_left_unmatched(): void
    {
        $mapping = app(ModuleRowImporter::class)
            ->guessMapping(['Овог', 'Утасны дугаар'], $this->fields());

        $this->assertNull($mapping['position_years']);
    }

    public function test_a_differently_named_award_column_is_recognised(): void
    {
        $fields = [
            ['name' => 'register_no', 'label' => 'Регистрийн дугаар'],
            [
                'name' => 'received_award',
                'label' => 'Шагналын төрөл',
                'aliases' => ['Авах шагнал', 'Авсан шагнал'],
            ],
        ];

        $mapping = app(ModuleRowImporter::class)
            ->guessMapping(['Регистрийн дугаар', 'Авах шагнал'], $fields);

        $this->assertSame(0, $mapping['register_no']);
        $this->assertSame(1, $mapping['received_award']);
    }

    public function test_a_short_header_does_not_match_a_long_label(): void
    {
        $fields = [
            ['name' => 'position', 'label' => 'Ажил, албан тушаал, өндөр настан бол үндсэн харьяалал'],
        ];

        // «Нас» нь урт нэрний дотор байгаа ч өөр багана.
        $mapping = app(ModuleRowImporter::class)->guessMapping(['Нас'], $fields);

        $this->assertNull($mapping['position']);
    }

    public function test_rows_survive_when_the_first_column_is_missing(): void
    {
        $importer = app(ModuleRowImporter::class);
        $fields = [
            ['name' => 'nominated_award', 'label' => 'Өргөн мэдүүлсэн шагналын төрөл'],
            ['name' => 'surname', 'label' => 'Овог'],
            ['name' => 'register_no', 'label' => 'Регистрийн дугаар'],
        ];

        $analysed = $importer->analyse([
            ['Овог', 'Регистрийн дугаар'],
            ['Жишээ', 'АА90010111'],
        ], $fields);

        $entries = $importer->build($analysed['rows'], $analysed['mapping'], $fields);

        // Эхний талбар хоосон ч мөр хадгалагдана.
        $this->assertCount(1, $entries);
        $this->assertSame('Жишээ', $entries[0]['surname']);
    }

    public function test_a_combined_name_column_is_split_on_import(): void
    {
        $user = User::factory()->create(['is_admin' => true]);

        app(AwardImporter::class)->store([
            ['surname' => 'Жадамбын Ганбаатар', 'register_no' => "ЕК77070871\nТТД:444072410433"],
        ], [
            'category' => 'governor_honor',
            'subtype' => 'juukh',
            'year' => 2024,
            'created_by' => $user->id,
        ]);

        $award = Award::query()->sole();

        $this->assertSame('Жадамбын', $award->surname);
        $this->assertSame('Ганбаатар', $award->given_name);
        // ТТД мөр хасагдана — зөвхөн регистр үлдэнэ.
        $this->assertSame('ЕК77070871', $award->register_no);
    }

    public function test_a_name_already_in_two_columns_is_left_alone(): void
    {
        $user = User::factory()->create(['is_admin' => true]);

        app(AwardImporter::class)->store([
            ['surname' => 'Буудай', 'given_name' => 'Энхтуяа', 'register_no' => 'ЕН77041405'],
        ], [
            'category' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 2025,
            'created_by' => $user->id,
        ]);

        $award = Award::query()->sole();

        $this->assertSame('Буудай', $award->surname);
        $this->assertSame('Энхтуяа', $award->given_name);
    }
}
