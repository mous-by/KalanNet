<?php

// Explanations read aloud ("Listen to the explanation" button) on the less obvious pages.
// One step = one short sentence: it is highlighted while it is read.
return [
    'bouton' => 'Listen to the explanation',
    'titre_carte' => 'Step-by-step explanation',
    'pause' => 'Pause',
    'reprendre' => 'Resume',
    'arreter' => 'Stop',
    'fermer' => 'Close',
    'voix' => 'Voice',
    'etape' => 'Step',
    'sans_voix' => 'This browser cannot read aloud: follow the written steps below.',
    'voix_absente' => 'No voice in this language is installed on this device: another voice is used. The steps remain written below.',

    'emargement_enseignant' => [
        'titre' => 'Fill in my sign-in sheet',
        'etapes' => [
            'You are on the Sign-in Sheets page, in the Teachers menu.',
            'Click the New sign-in sheet button, at the top right.',
            'Your name is already filled in. Choose the class, then the subject you taught.',
            'Enter the number of hours actually taught.',
            'Choose the lesson from the curriculum. If it does not exist, type the lesson you taught.',
            'Check the term, the school year, the date and the time. The chapter is optional.',
            'Click Save. Your sign-in sheet appears in the list with the status Pending.',
            'It only counts in your hours once the administration has validated it.',
        ],
    ],
    'emargement_pour_enseignant' => [
        'titre' => 'Fill in a teacher’s sign-in sheet',
        'etapes' => [
            'You are on the Sign-in Sheets page, in the Teachers menu.',
            'Click the New sign-in sheet button, at the top right. If the button is greyed out, subjects must first be assigned to teachers, in the class record.',
            'At the top of the window, tick the contract type, CDI, CDD or VCT, to shorten the list of teachers.',
            'Choose the teacher, then the class and the subject they taught.',
            'Enter the number of hours actually taught. For a part-time teacher, these hours are used to calculate their pay.',
            'Choose the lesson from the curriculum, or type the lesson taught.',
            'Check the term, the school year, the date and the time, then click Save.',
            'The sign-in sheet is first Pending. The person allowed to validate then clicks the Validate button on its line.',
            'A validated sign-in sheet can no longer be changed.',
        ],
    ],

    'comptes' => [
        'titre' => 'Give an account to a teacher or a parent',
        'etapes' => [
            'The person must first have a record: the teacher in Teachers, the parent in Parents, with an e-mail or a phone number.',
            'Here, in Configuration, Users, click the Add button.',
            'At the top of the form, tick the type: Teachers or Parents. The form changes with your choice.',
            'Choose the person from the list. Their e-mail and phone number are filled in from their record.',
            'Click Send. A temporary password is shown only once: write it down and hand it to the person.',
            'It is valid for 72 hours. At first login, the person chooses their own password.',
            'You then reach their permissions: the basic permissions are already given, you can add more.',
            'The Teachers and Parents tabs on this page list the accounts already created.',
        ],
    ],
    'compte_enseignant' => [
        'titre' => 'Create a teacher’s account',
        'etapes' => [
            'The Teachers type is ticked: the account will be linked to a teacher’s record.',
            'In the Teacher list, choose the person. If they are not there, first create their record in Teachers, Add Teacher.',
            'Their e-mail and phone number come from their record. Correct the record if either is wrong.',
            'Click Send. Write down the temporary password shown and give it to the teacher. It is valid for 72 hours.',
            'At first login, the teacher chooses their own password. They can fill in their sign-in sheet and enter grades if you give them permission.',
        ],
    ],
    'compte_parent' => [
        'titre' => 'Create a parent’s account',
        'etapes' => [
            'The Parents type is ticked: the account will be linked to a student’s parent record.',
            'In the Parents list, choose the person. If they are not there, first create their record in Students and Parents, Student Parents.',
            'Their e-mail and phone number come from their record.',
            'Click Send. Write down the temporary password shown and give it to the parent. It is valid for 72 hours.',
            'With this account, the parent follows their children: grades, published report cards, absences and payments.',
        ],
    ],
    'compte_administrateur' => [
        'titre' => 'Create an administration account',
        'etapes' => [
            'The Administrators type is ticked: for the principal, the accountant, the supervisor and other administration staff.',
            'Fill in the full name, e-mail, contact, gender and position.',
            'Choose the role. A Manager only sees the levels of education you tick.',
            'Click Send. Write down the temporary password and give it to the person. It is valid for 72 hours.',
            'To give an account to a teacher or a parent, tick Teachers or Parents at the top of the form instead.',
        ],
    ],

    'emploi_du_temps' => [
        'titre' => 'Build a class timetable',
        'etapes' => [
            'First, the class must have its subjects and their teachers: this is done in the class record, Classes menu, Edit.',
            'Here, in Pedagogy, Timetable, choose the class and the school year.',
            'Click Edit Mode, above the grid.',
            'In each cell, day by day and hour by hour, choose the subject. The subject’s teacher is filled in automatically; you can change it.',
            'Adjust the start and end time of the lesson if needed.',
            'For a break or the lunch break, choose its length between two lessons.',
            'The small red cross in a cell removes that lesson.',
            'Click Save the Timetable. Switch back to Reading Mode to see it, then print it or download the PDF.',
            'Teachers then find their own timetable, and the sign-in sheet suggests the lesson of the day.',
        ],
    ],

    'notes' => [
        'titre' => 'Enter grades',
        'etapes' => [
            'You are in Tests and Evaluations, Grades and Evaluations.',
            'First way: click Prepare an evaluation. Choose the date, the title, the class, the subject, the year, the grade type and the period.',
            'Click Create the evaluation sheet. In the list, then click Enter the grades for this evaluation.',
            'Type each student’s grade, then click Save the grades.',
            'Second way, faster for copying paper sheets: click Quick grade entry.',
            'Choose the class, the year, what you are entering and the period, then type the grades subject by subject. The Enter key moves to the next student.',
            'In both cases, the grades must be validated: click Validate in the list. Pending grades do not appear on report cards.',
        ],
    ],
    'notes_saisie' => [
        'titre' => 'Enter the grades for this evaluation',
        'etapes' => [
            'The evaluation sheet is shown at the top: class, subject, grade type and period.',
            'Type each student’s grade in the Grade column. The maximum is shown in the column title.',
            'Click Save the grades, at the bottom of the page.',
            'If a message says Validation pending, the grades will only appear on report cards once they are validated, in the list of evaluations.',
        ],
    ],

    'bulletins' => [
        'titre' => 'Generate report cards',
        'etapes' => [
            'First, the grades for the period must be entered and validated, in Grades and Evaluations.',
            'Here, in Generate Report Cards, click Generate, on the class line.',
            'Choose the school year and the period. For a monthly test, choose the Monthly test mode and the month.',
            'Choose the report card template. The choice is kept for this class.',
            'The list of students appears. Tick the students to print and click Print selection, or click Whole class.',
            'The PDF file of the report cards opens: print it or save it.',
            'Click Publish so that parents can see the report cards in their account.',
            'If there are no report cards, a message tells you how many grades are still waiting for validation.',
        ],
    ],
];
