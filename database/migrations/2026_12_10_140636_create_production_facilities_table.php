<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_facilities', function (Blueprint $table) {
            $table->id();
            foreach (['ru', 'en', 'uz'] as $locale) {
                $table->string('name_'.$locale);
                $table->text('summary_'.$locale);
                $table->text('details_'.$locale)->nullable();
            }
            $table->string('image_path');
            $table->json('gallery_paths')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();

        foreach ($this->defaultFacilities() as $index => $facility) {
            DB::table('production_facilities')->insert([
                'name_ru' => $facility['ru'][0],
                'summary_ru' => $facility['ru'][1],
                'details_ru' => implode("\n", $facility['ru'][2]),
                'name_en' => $facility['en'][0],
                'summary_en' => $facility['en'][1],
                'details_en' => implode("\n", $facility['en'][2]),
                'name_uz' => $facility['uz'][0],
                'summary_uz' => $facility['uz'][1],
                'details_uz' => implode("\n", $facility['uz'][2]),
                'image_path' => 'gurlan-assets/production/'.$facility['photos'][0],
                'gallery_paths' => json_encode(array_map(
                    fn (string $photo): string => 'gurlan-assets/production/'.$photo,
                    array_slice($facility['photos'], 1),
                )),
                'sort_order' => $index + 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('production_facilities');
    }

    /** @return list<array{ru: array{string, string, list<string>}, en: array{string, string, list<string>}, uz: array{string, string, list<string>}, photos: list<string>}> */
    private function defaultFacilities(): array
    {
        return [
            [
                'ru' => ['Прядильное производство', 'Производство пряжи с использованием оборудования Trützschler, Rieter, Zinser и Saurer.', ['Производство пряжи KD и OE', 'Современное оборудование ведущих брендов', 'Стабильное качество и высокая прочность продукции']],
                'en' => ['Spinning Production', 'Yarn production using equipment from Trützschler, Rieter, Zinser and Saurer.', ['KD and OE yarn production', 'Modern equipment from leading brands', 'Consistent quality and high product strength']],
                'uz' => ['Yigiruv ishlab chiqarishi', 'Trützschler, Rieter, Zinser va Saurer uskunalarida ip-kalava ishlab chiqariladi.', ['KD va OE usullarida ip-kalava ishlab chiqarish', 'Yetakchi brendlarning zamonaviy uskunalari', 'Barqaror sifat va mahsulotning yuqori mustahkamligi']],
                'photos' => ['production_s1/DSC04440.jpg', 'production_s5/DSC04386.jpg'],
            ],
            [
                'ru' => ['Вязальное производство', 'Производство трикотажных полотен на оборудовании Mayer, Orizio, Pilotelli и Vilike.', ['Производство трикотажных полотен различных типов', 'Технологии Mayer, Orizio, Pilotelli', 'Гибкость под требования заказчика']],
                'en' => ['Knitting Production', 'Knitted fabrics made on equipment by Mayer, Orizio, Pilotelli and Vilike.', ['Different types of knitted fabrics', 'Mayer, Orizio and Pilotelli technologies', 'Flexible production to customer requirements']],
                'uz' => ['Trikotaj ishlab chiqarishi', 'Mayer, Orizio, Pilotelli va Vilike uskunalarida trikotaj matolar tayyorlanadi.', ['Turli xil trikotaj matolar', 'Mayer, Orizio va Pilotelli texnologiyalari', 'Buyurtmachi talablariga moslashuvchan ishlab chiqarish']],
                'photos' => ['production_s1/DSC04323.jpg', 'production_s5/DSC04316.jpg'],
            ],
            [
                'ru' => ['Красильное производство', 'Окрашивание тканей с применением технологий Corino, Ferraro и Odesi.', ['Окрашивание тканей с контролем качества', 'Технологии Corino, Ferraro, Odesi', 'Стойкость цвета и экологичные процессы']],
                'en' => ['Dyeing Production', 'Fabric dyeing using technologies from Corino, Ferraro and Odesi.', ['Fabric dyeing with quality control', 'Corino, Ferraro and Odesi technologies', 'Color fastness and eco-friendly processes']],
                'uz' => ['Bo‘yash ishlab chiqarishi', 'Matolar Corino, Ferraro va Odesi texnologiyalari yordamida bo‘yaladi.', ['Sifat nazorati bilan matolarni bo‘yash', 'Corino, Ferraro va Odesi texnologiyalari', 'Rang mustahkamligi va ekologik jarayonlar']],
                'photos' => ['production_s1/kras.jpg', 'production_s5/DSC01066-optimized.jpg'],
            ],
            [
                'ru' => ['Швейное производство', 'Производство готовых изделий на оборудовании Juki, Kansai, Jack и Herbert Pavagon.', ['Трафаретная печать и нанесение принтов', 'Производство готовых изделий полного цикла', 'Оборудование Fabrobrand, Juki, Kansai, Jack', 'До 9 млн изделий в год']],
                'en' => ['Sewing Production', 'Finished garments made on equipment from Juki, Kansai, Jack and Herbert Pavagon.', ['Screen printing and design application', 'Full-cycle garment production', 'Fabrobrand, Juki, Kansai and Jack equipment', 'Up to 9 million garments a year']],
                'uz' => ['Tikuv ishlab chiqarishi', 'Juki, Kansai, Jack va Herbert Pavagon uskunalarida tayyor kiyimlar tikiladi.', ['Shablonli bosma va naqsh tushirish', 'To‘liq siklli tayyor kiyim ishlab chiqarish', 'Fabrobrand, Juki, Kansai va Jack uskunalari', 'Yiliga 9 million donagacha kiyim']],
                'photos' => ['production_s1/DSC04173.jpg', 'production_s5/DSC04263.jpg'],
            ],
            [
                'ru' => ['Производство трафаретной печати', 'Трафаретное нанесение рисунков на ткань с использованием оборудования Fabrobrand.', ['Трафаретное нанесение рисунков на ткань', 'Овальные и ротационные печатные машины', 'Контроль цвета и качества печати']],
                'en' => ['Screen Printing Production', 'Fabric designs are applied through screen printing using Fabrobrand equipment.', ['Screen-printed designs on fabric', 'Oval and rotary printing equipment', 'Colour and quality control']],
                'uz' => ['Trafaretli bosma ishlab chiqarishi', 'Matoga shablon orqali naqshlar tushiriladi, bu jarayonda Fabrobrand uskunalari qo‘llaniladi.', ['Matoga shablon orqali naqsh tushirish', 'Oval va dumaloq bosma uskunalari', 'Rang va sifat nazorati']],
                'photos' => ['production_s5/screen-printing-workshop.png'],
            ],
        ];
    }
};
