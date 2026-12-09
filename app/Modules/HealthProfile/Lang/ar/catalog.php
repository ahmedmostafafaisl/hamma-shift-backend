<?php

declare(strict_types=1);

return [
    'sexes' => ['male' => 'ذكر', 'female' => 'أنثى'],
    'diet_goals' => ['lose_weight' => 'إنقاص الوزن', 'maintain' => 'المحافظة على الوزن', 'gain_weight' => 'زيادة الوزن'],
    'activity_levels' => [
        'sedentary' => 'قليل الحركة (بلا تمارين تقريباً)',
        'light' => 'نشاط خفيف',
        'moderate' => 'نشاط متوسط',
        'active' => 'نشاط عالٍ',
    ],
    'conditions' => [
        'diabetes_type_1' => 'السكري من النوع الأول',
        'diabetes_type_2' => 'السكري من النوع الثاني',
        'hypertension' => 'ارتفاع ضغط الدم',
        'heart_disease' => 'أمراض القلب',
        'kidney_disease' => 'أمراض الكلى',
        'asthma' => 'الربو',
        'copd' => 'مرض الانسداد الرئوي المزمن',
        'epilepsy' => 'الصرع',
        'pregnancy' => 'الحمل',
        'celiac_disease' => 'الداء البطني (حساسية القمح)',
    ],
    'allergens' => [
        'gluten' => 'الحبوب المحتوية على الغلوتين',
        'crustaceans' => 'القشريات',
        'eggs' => 'البيض',
        'fish' => 'الأسماك',
        'peanuts' => 'الفول السوداني',
        'soybeans' => 'فول الصويا',
        'milk' => 'الحليب',
        'tree_nuts' => 'المكسرات',
        'celery' => 'الكرفس',
        'mustard' => 'الخردل',
        'sesame' => 'السمسم',
        'sulphites' => 'الكبريتيت',
        'lupin' => 'الترمس',
        'molluscs' => 'الرخويات',
    ],
    'relationships' => [
        'spouse' => 'الزوج أو الزوجة',
        'parent' => 'الأب أو الأم',
        'child' => 'الابن أو الابنة',
        'sibling' => 'الأخ أو الأخت',
        'relative' => 'قريب آخر',
        'friend' => 'صديق',
        'group_leader' => 'قائد المجموعة أو الحملة',
        'other' => 'أخرى',
    ],
];
