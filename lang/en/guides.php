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

    // Guides shown automatically at the top of the page with this route name ("page_" + route, dots as "_");
    // a "_supadmin" variant (account role in lower case) replaces the guide for that kind of account.
    'page_inscriptions_create' => [
        'titre' => 'Enrol a pupil',
        'etapes' => [
            'You are on the Individual enrolment tab. The two other tabs enrol a whole class from Excel, and re-enrol pupils from one year to the next.',
            'Fill in the pupil’s first name, last name and gender. Fields marked with a star are required.',
            'If possible, add the date and place of birth, the address and the registration number.',
            'Choose the class and the school year. The payment plan of this class then appears: choose it.',
            'If the pupil is a social case, tick the box and give the nature of the case and the fee for the year: this amount replaces the plan.',
            'If the parent already has a record, choose them in the list and give the relationship. Otherwise, leave No link for now.',
            'Add the photo if you have it, then click Validate enrolment.',
        ],
    ],
    'page_inscriptions_group_create' => [
        'titre' => 'Enrol a whole class from Excel',
        'etapes' => [
            'First click Download the Excel template, on the right.',
            'Fill in one row per pupil: at least first name, last name and gender. For a pupil funded by the State, put Yes in that column.',
            'Come back here and choose the completed file.',
            'Choose the class and the school year, then the payment plan. If no plan exists, create it first in Finances, Payment plan.',
            'Check the enrolment date, then click Import and enrol.',
            'The enrolled pupils then appear in the class list.',
        ],
    ],
    'page_inscriptions_reinscription' => [
        'titre' => 'Re-enrol pupils for the new year',
        'etapes' => [
            'Choose the pupils’ current class and current year.',
            'Choose the target year, that is the new school year.',
            'The class of the pupils who move up is found automatically when possible. You can also choose it.',
            'Click Prepare the list. For each pupil, KalanNet suggests a decision from their averages: moves up, repeats, or leaves.',
            'Check each row. Change the final decision or the final class if needed, and add a remark.',
            'Tick the pupils to re-enrol, then click Validate the ticked pupils.',
        ],
    ],
    'page_eleves_index' => [
        'titre' => 'Find and manage a pupil',
        'etapes' => [
            'Choose the class and the school year, or type the name or registration number in Search, then click Search.',
            'The list shows the pupils with their photo, registration number and enrolment date.',
            'At the end of the row, the three-dot menu lets you edit the pupil’s record.',
            'Transfer is for a pupil leaving for another school: you give their work and conduct for the transfer certificate.',
            'Remove from the active list takes the pupil out of the lists without erasing their history.',
        ],
    ],
    'page_classes_index' => [
        'titre' => 'The school’s classes',
        'etapes' => [
            'The list shows the classes of the current year. Change the year at the top to see other years, or choose All years.',
            'Type in the search box to narrow the list at once: class name, field, cycle or intake.',
            'For modular training, the Cycle, Field and Intake lists combine with the search.',
            'The headcount gives the number of pupils in the class for the chosen year.',
            'The three-dot menu at the end of the row opens the class, edits it, prepares its timetable or its report cards.',
            'For a modular class, this menu opens Modules and marks.',
        ],
    ],
    'page_finances_paiements' => [
        'titre' => 'Collect school fees',
        'etapes' => [
            'A cash register must be active before any collection. Otherwise, first open Finances, Cash register.',
            'Choose the class, the year and the period. The list of pupils to pay appears automatically.',
            'The tabs at the top filter by payment type: monthly, quarterly, yearly, by instalment, or cooperative for a public school.',
            'Choose the payment method: cash, mobile money, cheque or transfer.',
            'Type the amount received on the pupil’s row: the box ticks itself. You can search for a pupil by name.',
            'Click Validate payments. A window sums up the amounts: check, then click Yes, save.',
            'The receipt can then be printed or sent to the parent.',
        ],
    ],
    'page_finances_caisse' => [
        'titre' => 'The school’s cash register',
        'etapes' => [
            'At the top you see the initial balance and the current balance of the active register.',
            'If there is no active register, create one: give a label, the initial amount, and tick Active.',
            'Cash in records money received outside school fees, for example a gift or a sale.',
            'Cash out records money leaving the register.',
            'For each operation, choose the school year, the date, the reason and the amount, then send.',
            'The movement log at the bottom lists all ins and outs with their status.',
        ],
    ],
    'page_finances_depenses' => [
        'titre' => 'Record an expense',
        'etapes' => [
            'Expenses leave the active cash register, whose current balance is shown at the top.',
            'Click New expense, give the reason and the amount, then save.',
            'The expense is first Pending. It is taken from the register once validated by someone with the permission.',
            'The list shows who requested and who validated each expense.',
        ],
    ],
    'page_enseignants_presences' => [
        'titre' => 'Track teachers’ attendance',
        'etapes' => [
            'Filter by teacher, by period or by status: Pending or Validated.',
            'Each row shows the lessons taught and the number of hours.',
            'Validate the checked attendance with the row’s button: only validated hours count for pay.',
        ],
    ],
    'page_enseignants_salaires' => [
        'titre' => 'Pay the teachers',
        'etapes' => [
            'At the top, four boxes sum up the period: the number of teachers, what is due, what is already paid, and what remains.',
            'Choose the month, the year, the basis of calculation and, if needed, a single teacher. The list updates itself.',
            'The Attendance sheets basis computes part-time teachers’ pay from validated hours.',
            'In Grouped payment of arrears, give the payment date.',
            'On each row, check the month’s salary, what is already paid and what remains, then type the amount to pay now.',
            'Save: the amount leaves the cash register, and the payslip can be printed as a PDF.',
        ],
    ],
    'page_abonnements_index' => [
        'titre' => 'Pay the school’s subscription',
        'etapes' => [
            'At the top, the subscription status shows until when your school is covered.',
            'In Submit a payment, choose the plan. The amount to pay appears.',
            'Make the deposit to one of the numbers shown, by Orange Money, Moov or another channel offered.',
            'Choose the channel used and, if you have it, the transfer reference.',
            'Take a photo of the receipt or a screenshot of the transfer with the Capture button, or choose the image.',
            'Send. Your subscription is activated as soon as the deposit is confirmed, and you receive your receipt by notification and e-mail.',
            'My payment receipts and the history of your requests are further down this page.',
        ],
    ],
    'page_abonnements_index_supadmin' => [
        'titre' => 'Validate schools’ payments',
        'etapes' => [
            'Requests to validate lists the payment proofs sent by schools. Filter on Pending.',
            'Open the proof and compare it with the deposit actually received on your account.',
            'If the deposit has arrived, click Validate: the school’s subscription is extended and its receipt is sent automatically.',
            'Otherwise, click Reject, giving the reason if needed.',
            'Further down, you set the plans and their prices, the membership fees of new schools and the deposit channels.',
        ],
    ],
    'page_modulaire_index' => [
        'titre' => 'Modular training',
        'etapes' => [
            'This page lists the modular training classes, that is the cohorts, by cycle, field and intake.',
            'Click a cohort to see its modules, enter marks and print documents.',
            'At the top, Marking fees gives what each marking teacher is owed.',
            'Former learners keeps the graduates, and Report tables prepares the tables of the start-of-year report.',
            'Cycles, fields, modules and cohorts are created in Settings, Modular training.',
        ],
    ],
    'page_modulaire_classe' => [
        'titre' => 'A cohort: modules, marks and documents',
        'etapes' => [
            'The list shows the cohort’s assessed modules, with their session and status. Type in the search to find a module.',
            'Click Marks at the end of a module to enter or correct its marks.',
            'Module trainers, at the top, gives a teacher to each module: they become the marker.',
            'Further down, choose a document, for example the individual transcript or the attendance certificate, choose the learner, then click Open the document.',
            'If a learner leaves the school: in the cohort’s pupil list, three-dot menu of their row, Transfer. They leave the marks and reports, and their marks are kept.',
            'At the end of the cycle, add the graduates to the former learners.',
        ],
    ],
    'page_modulaire_saisie' => [
        'titre' => 'Enter a module’s marks',
        'etapes' => [
            'At the top, check the session, the session date and the marker.',
            'Type each learner’s mark. It saves itself, and the cursor moves to the next learner as soon as the mark is complete.',
            'An absent learner: tick Abs. on their row. They get zero.',
            'To remove a mark entered by mistake, just empty the box: the mark is removed when saving.',
            'When all marks are in, click Close the session. Those summoned without a mark are marked absent, and marking fees are counted.',
            'After closing, a mark changes only with a reason, and every change is logged.',
        ],
    ],
    'page_modulaire_frais' => [
        'titre' => 'Teachers’ marking fees',
        'etapes' => [
            'Choose the month and the year, then click Show.',
            'Each teacher has a block: the modules marked, the number of scripts, what is owed, what is paid and what remains.',
            'For a single teacher, choose their name in the All teachers list.',
            'PDF sheet prints the teacher’s sheet with signatures. Statement as PDF prints all teachers for the month.',
            'Pay records a payment: the amount leaves the cash register, and payment can be made in several parts.',
            'An orange box flags closed sessions without a marker: click the module to choose the marker.',
        ],
    ],
    'page_configuration_modulaire' => [
        'titre' => 'Set up modular training',
        'etapes' => [
            'Start with the Cycles tab: for example BT and CAP, with their normal and maximum length.',
            'In Fields and modules, create the fields and their modules, or load a module framework from the Framework tab.',
            'In the Classes tab, create the cohorts: a cycle, a field, an intake, and a group if needed.',
            'In Calculation and fees, set the mark kept, the average and the marking fee rate.',
            'Also give the title and name of the Director of studies, printed under their signature.',
        ],
    ],
];
