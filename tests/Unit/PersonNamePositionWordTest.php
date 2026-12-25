<?php

namespace Tests\Unit;

use App\Support\PersonName;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Албан тушаалын үг нэрийн дотор орсон ч хүний нэр хэвээр үлдэнэ.
 *
 * «Сумъяа» дотор «сум», «Энхтөвшин» дотор «төв» байдаг — эдгээрийг
 * байгууллагын нэр гэж андуурвал тухайн хүнд нэвтрэх эрх үүсэхгүй.
 */
class PersonNamePositionWordTest extends TestCase
{
    public static function names(): array
    {
        return [
            ['Сумъяа'],
            ['Сумъяабазар'],
            ['Энхтөвшин'],
            ['Н.Энхтөвшин'],
            ['Б.Мөнхтөвшин'],
            ['Б.Төвшинжаргал'],
            ['Энх-Эрдэнэ'],
            ['Ц.Сансармаа'],
        ];
    }

    public static function positions(): array
    {
        return [
            ['Сайншанд сум'],
            ['Сумын засаг дарга'],
            ['Хэлтсийн дарга'],
            ['Тамгын газар'],
            ['Онцгой байдлын алба'],
            ['Эрүүл мэндийн төв'],
            ['Ерөнхий нягтлан бодогч'],
            ['Ахлах мэргэжилтэн'],
            ['Архивын эрхлэгч'],
            ['Засаг даргын орлогч'],
        ];
    }

    #[DataProvider('names')]
    public function test_хүний_нэрийг_зөв_таина(string $name): void
    {
        $this->assertTrue(PersonName::isPerson($name), $name.' — хүний нэр байх ёстой.');
    }

    #[DataProvider('positions')]
    public function test_албан_тушаалыг_нэр_гэж_үзэхгүй(string $value): void
    {
        $this->assertFalse(PersonName::isPerson($value), $value.' — хүний нэр биш.');
    }

    public function test_овог_нэрийг_богиносгоно(): void
    {
        $this->assertSame('С.Энх-Эрдэнэ', PersonName::short('Сумъяа Энх-Эрдэнэ'));
    }
}
