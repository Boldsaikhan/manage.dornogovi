<?php

/**
 * Дотоод модулиудын бүртгэл.
 * key — эрх/маршрут; route — Ziggy нэр; group — хажуугийн цэсийн бүлэг.
 */
return [
    'groups' => [
        'documents' => 'Бичиг хэрэг',
        'legal' => 'Эрх зүйн акт, тогтоол',
        'hr' => 'Хүний нөөц',
        'work' => 'Ажлын удирдлага',
        'knowledge' => 'Мэдээлэл, сургалт',
        'admin' => 'Удирдлага',
        'dashboard' => 'Самбар',
    ],

    'items' => [
        [
            'key' => 'dept_dashboard',
            'label' => 'Албан хаагчийн самбар',
            'route' => 'dept.dashboard',
            'group' => 'dashboard',
            'icon' => 'chart',
            // Харах (хамааралтай) = зөвхөн өөрт холбоотой чөлөө, томилолт, төлөвлөгөө, ажлын хэсэг.
            'own_scope' => 'dashboard',
            'own_levels' => ['view_own'],
        ],
        [
            'key' => 'tasks',
            'label' => 'Үүрэг даалгавар',
            'route' => 'tasks.index',
            'group' => 'work',
            'icon' => 'clipboard',
            'own_scope' => 'task_assignee',
            // «Удирдах (хэлтсийн)» — зөвхөн өөрийн нэгжийн хэсэгт.
            'unit_scope' => true,
        ],
        [
            'key' => 'work_groups',
            'label' => 'Ажлын хэсэг',
            'route' => 'work-groups.index',
            'group' => 'work',
            'icon' => 'users',
            'own_scope' => 'lead_user_id',
        ],
        [
            'key' => 'plans',
            'label' => 'Төлөвлөгөө',
            'route' => 'plans.index',
            'group' => 'work',
            'icon' => 'calendar',
            'own_scope' => 'created_by',
        ],
        [
            'key' => 'meetings',
            'label' => 'Хурлын тэмдэглэл',
            'route' => 'meetings.index',
            'group' => 'work',
            'icon' => 'mic',
            'own_scope' => 'created_by',
        ],
        [
            'key' => 'reports',
            'label' => 'Тайлан мэдээлэл',
            'route' => 'reports.index',
            'group' => 'legal',
            'icon' => 'chart',
            'own_scope' => 'created_by',
        ],
        [
            'key' => 'regulations',
            'label' => 'Дотоод журам',
            'route' => 'regulations.index',
            'group' => 'documents',
            'icon' => 'book',
            // Харах (хамааралтай) = бүх журам үзнэ; оруулах/удирдах хамааралтай = зөвхөн өөрийн оруулсан.
            'own_scope' => 'public_read_own_write',
        ],
        [
            'key' => 'decrees',
            'label' => 'Захирамж, тушаал',
            'route' => 'decrees.index',
            'group' => 'documents',
            'icon' => 'file',
            // «Хамааралтай» = тухайн албан хаагчийн нэр дээр бүртгэгдсэн
            // захирамж, тушаал, бланк. Бүгдийг үзүүлэхийг хүсвэл
            // «Харах (бүгд)» гэж тохируулна.
            'own_scope' => 'person_name',
        ],
        [
            'key' => 'contracts',
            'label' => 'Гэрээний дугаар',
            'route' => 'contracts.index',
            'group' => 'documents',
            'icon' => 'hash',
        ],
        [
            'key' => 'legal_acts',
            'label' => 'Салбарын хууль',
            'route' => 'legal-acts.index',
            'group' => 'legal',
            'icon' => 'book',
            // Бүгд хардаг, өөрийн оруулсныг нь л засдаг.
            'own_scope' => 'public_read_own_write',
        ],
        [
            'key' => 'sector_indicators',
            'label' => 'Салбарын үзүүлэлт',
            'route' => 'indicators.index',
            'group' => 'legal',
            'icon' => 'chart',
            // «Удирдах (хэлтсийн)» — зөвхөн өөрийн нэгжийн үзүүлэлт.
            'unit_scope' => true,
        ],
        [
            'key' => 'legal_structure',
            'label' => 'Бүтэц, хандах эрх',
            'route' => 'legal-structure.index',
            'group' => 'legal',
            'icon' => 'settings',
        ],
        [
            'key' => 'archives',
            'label' => 'Архив',
            'route' => 'archives.index',
            'group' => 'documents',
            'icon' => 'archive',
            /*
             * Хамааралтай = тухайн албан хаагчийн хариуцах хадгаламжийн
             * нэгж, эсвэл өөрийнх нь нэмсэн мөр. Бүгдийг үзүүлэхийг
             * хүсвэл «Харах (бүгд)» гэж тохируулна.
             */
            'own_scope' => 'archive_responsible',
            'own_levels' => ['view_own', 'edit_own', 'manage_own'],
        ],
        [
            'key' => 'doc_standards',
            'label' => 'Бичиг хэргийн стандарт',
            'route' => 'doc-standards.index',
            'group' => 'documents',
            'icon' => 'book',
        ],
        [
            'key' => 'time_registry',
            'label' => 'Цаг ашиглалт',
            'route' => 'time-registry.index',
            'group' => 'hr',
            'icon' => 'clock',
            // Зөвхөн хардаг хуудас — ээлжийн амралт, томилолт, чөлөөг нэгтгэнэ.
            'own_levels' => ['view_own'],
            'own_scope' => 'person_name',
        ],
        [
            'key' => 'leaves',
            'label' => 'Чөлөөний бүртгэл',
            'route' => 'leaves.index',
            'group' => 'hr',
            'icon' => 'calendar',
            'own_scope' => 'person_name',
        ],
        [
            'key' => 'annual_leaves',
            'label' => 'Ээлжийн амралт',
            'route' => 'annual-leaves.index',
            'group' => 'hr',
            'icon' => 'calendar',
            'own_scope' => 'person_name',
        ],
        [
            'key' => 'assignments',
            'label' => 'Томилолтын бүртгэл',
            'route' => 'assignments.index',
            'group' => 'hr',
            'icon' => 'plane',
            'own_scope' => 'user_id',
        ],
        [
            'key' => 'foreign-trips',
            'label' => 'Гадаадад зорчих хүсэлт',
            'route' => 'foreign-trips.index',
            'group' => 'hr',
            'icon' => 'globe',
            'own_scope' => 'person_name',
        ],
        [
            'key' => 'phone_directory',
            'label' => 'Утасны жагсаалт',
            'route' => 'phone-directory.index',
            'group' => 'hr',
            'icon' => 'phone',
        ],
        [
            'key' => 'awards',
            'label' => 'Шагнал',
            'route' => 'awards.index',
            'group' => 'hr',
            'icon' => 'award',
            'own_scope' => 'award_person',
        ],
        [
            'key' => 'onboarding',
            'label' => 'Гарын авлага, сургалт',
            'route' => 'onboarding.index',
            'group' => 'knowledge',
            'icon' => 'graduation',
        ],
        [
            'key' => 'ai',
            'label' => 'Manage AI',
            'route' => 'ai.index',
            'group' => 'knowledge',
            'icon' => 'sparkles',
        ],
        // «Файлын сан» — Системийн тохиргоо → Файлууд (админ).
    ],
];
