<?php

declare(strict_types=1);

return [
    'sexes' => ['male' => 'Male', 'female' => 'Female'],
    'diet_goals' => ['lose_weight' => 'Lose weight', 'maintain' => 'Maintain weight', 'gain_weight' => 'Gain weight'],
    'activity_levels' => [
        'sedentary' => 'Sedentary (little or no exercise)',
        'light' => 'Lightly active',
        'moderate' => 'Moderately active',
        'active' => 'Very active',
    ],
    'conditions' => [
        'diabetes_type_1' => 'Type 1 diabetes',
        'diabetes_type_2' => 'Type 2 diabetes',
        'hypertension' => 'High blood pressure',
        'heart_disease' => 'Heart disease',
        'kidney_disease' => 'Kidney disease',
        'asthma' => 'Asthma',
        'copd' => 'Chronic lung disease (COPD)',
        'epilepsy' => 'Epilepsy',
        'pregnancy' => 'Pregnancy',
        'celiac_disease' => 'Celiac disease',
    ],
    'relationships' => [
        'spouse' => 'Spouse',
        'parent' => 'Parent',
        'child' => 'Child',
        'sibling' => 'Brother or sister',
        'relative' => 'Other relative',
        'friend' => 'Friend',
        'group_leader' => 'Group or campaign leader',
        'other' => 'Other',
    ],
];
