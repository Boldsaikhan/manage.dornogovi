<script setup>
/**
 * Стандартыг цаасан дээр зураглаж харуулна.
 *
 * Цаасны харьцаа нь жинхэнэ ISO 216 хэмжээнээс гарна — А5 нь А4-ээс
 * бодитоор жижиг харагдана. Бүрдлийн БАЙРЛАЛ нь схем: 214 дүгээр
 * тогтоол захын миллиметрийг заагаагүй тул зурагт тоо бичихгүй.
 */
import { computed } from 'vue';

const props = defineProps({
    paper: { type: Object, default: null },
    // Жагсаалтад жижиг, дэлгэрэнгүйд том.
    size: { type: String, default: 'md' },
    // Дугаарласан тайлбарыг доор нь гаргах эсэх.
    withLegend: { type: Boolean, default: false },
});

/** Хамгийн өндөр цаасны өндөр — бүх хуудсыг нэг хэмжүүрээр зурна. */
const scale = computed(() => (props.size === 'sm' ? 0.46 : 0.78));

const sheets = computed(() => props.paper?.sheets || []);

const boxStyle = (sheet) => ({
    width: `${sheet.width_mm * scale.value}px`,
    height: `${sheet.height_mm * scale.value}px`,
});

/** Бүрдлийг хуудасны бүсээр нь бүлэглэнэ. */
const bands = [
    { key: 'head', label: 'Толгой' },
    { key: 'meta', label: 'Дугаар, огноо' },
    { key: 'body', label: 'Бичвэр' },
    { key: 'sign', label: 'Гарын үсэг' },
    { key: 'review', label: 'Тэмдэглэл' },
    { key: 'foot', label: 'Хөл' },
];

const bandsOf = (sheet) => bands
    .map((band) => ({ ...band, zones: (sheet.zones || []).filter((z) => z.area === band.key) }))
    .filter((band) => band.zones.length > 0);

const allZones = computed(() => sheets.value.flatMap((sheet) => sheet.zones || []));
</script>

<template>
    <div v-if="paper && sheets.length > 0" class="space-y-3">
        <div class="flex flex-wrap items-end gap-5">
            <figure v-for="(sheet, index) in sheets" :key="index" class="shrink-0">
                <div
                    class="ui-paper relative flex flex-col gap-1 overflow-hidden"
                    :style="boxStyle(sheet)"
                >
                    <!-- Захын хүрээ: тасархай зураас — хэмжээг журам заагаагүй -->
                    <span class="ui-paper__margin" aria-hidden="true" />

                    <div class="relative flex h-full flex-col gap-1 p-[8%]">
                        <div
                            v-for="band in bandsOf(sheet)"
                            :key="band.key"
                            class="ui-paper__band"
                            :class="[
                                `ui-paper__band--${band.key}`,
                                band.key === 'body' ? 'flex-1' : '',
                            ]"
                        >
                            <p
                                v-for="zone in band.zones"
                                :key="zone.n"
                                class="ui-paper__zone"
                            >
                                <span class="ui-paper__chip">{{ zone.n }}</span>
                                <span v-if="size !== 'sm'" class="ui-clamp-2">{{ zone.label }}</span>
                            </p>
                        </div>
                    </div>

                    <span class="ui-paper__size">{{ sheet.width_mm }}×{{ sheet.height_mm }}</span>
                </div>
                <figcaption v-if="sheet.caption && size !== 'sm'" class="mt-1.5 max-w-[14rem] text-center text-[11px] leading-snug text-slate-500">
                    {{ sheet.caption }}
                </figcaption>
            </figure>
        </div>

        <p v-if="size !== 'sm'" class="text-[11px] leading-snug text-slate-500">
            <span v-if="!paper.exact" class="font-semibold text-slate-600">Схем. </span>{{ paper.note }}
        </p>

        <ol v-if="withLegend && allZones.length > 0" class="grid gap-2 md:grid-cols-2">
            <li v-for="(zone, index) in allZones" :key="`${zone.n}-${index}`" class="ui-card flex gap-3 p-3">
                <span class="ui-paper__chip ui-paper__chip--lg">{{ zone.n }}</span>
                <div>
                    <p class="text-sm leading-snug text-slate-800">{{ zone.label }}</p>
                    <p class="mt-0.5 text-[11px] text-brand-navy-600">Заалт {{ zone.clause }}</p>
                </div>
            </li>
        </ol>
    </div>
</template>
