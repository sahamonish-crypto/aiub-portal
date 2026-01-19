<?php
declare(strict_types=1);

require_once __DIR__ . '/core/Csrf.php';

require_once __DIR__ . '/Controller/AuthController.php';
require_once __DIR__ . '/Controller/StudentController.php';
require_once __DIR__ . '/Controller/TeacherController.php';
require_once __DIR__ . '/Controller/AlumniController.php';
require_once __DIR__ . '/Controller/AdminController.php';
require_once __DIR__ . '/Controller/UploadController.php';

function view(string $path, array $data = []): void {
    extract($data);
    require __DIR__ . "/View/$path.php";
}

function require_login(): void {
    if (empty($_SESSION['user'])) {
        header("Location: index.php?page=login");
        exit;
    }
}

function require_role(array $roles): void {
    require_login();
    $role = $_SESSION['user']['role'] ?? '';
    if (!in_array($role, $roles, true)) {
        view('common/Unauthorized');
        exit;
    }
}

function dispatch(string $page): void {
    $auth   = new AuthController();
    $student= new StudentController();
    $teacher= new TeacherController();
    $alumni = new AlumniController();
    $admin  = new AdminController();
    $upload = new UploadController();

    switch ($page) {

        // ---------- Common ----------
        case 'home': view('common/Home'); break;
        case 'login': $auth->loginForm(); break;
        case 'login.post': $auth->login(); break;
        case 'logout': $auth->logout(); break;

        // ✅ Registration
        case 'role': $auth->rolePage(); break;

        case 'register.student': $auth->registerStudentForm(); break;
        case 'register.student.post': $auth->submitStudentRegistration(); break;

        case 'register.teacher': $auth->registerTeacherForm(); break;
        case 'register.teacher.post': $auth->submitTeacherRegistration(); break;

        case 'register.alumni': $auth->registerAlumniForm(); break;
        case 'register.alumni.post': $auth->submitAlumniRegistration(); break;


        // ---------- Student ----------
        case 'student.dashboard': require_role(['student']); $student->dashboard(); break;
        case 'student.profile': require_role(['student']); $student->profile(); break;
        case 'student.upload.post': require_role(['student']); $upload->uploadStudentFiles(); break;

        case 'student.internships': require_role(['student']); $student->internshipList(); break;
        case 'student.apply.ajax': require_role(['student']); $student->applyInternshipAjax(); break;

        case 'student.internship.applications': require_role(['student']); $student->myInternshipApplications(); break;

        case 'student.research.browse': require_role(['student']); $student->browseResearch(); break;
        case 'student.research.request.ajax': require_role(['student']); $student->requestSupervisorAjax(); break;
        case 'student.research.requests': require_role(['student']); $student->myResearchRequests(); break;

        case 'student.update': require_role(['student']); $student->updateInfoForm(); break;
        case 'student.update.post': require_role(['student']); $student->updateInfo(); break;

        case 'student.internships.search.ajax': require_role(['student']); $student->internshipsSearchAjax(); break;
        case 'student.research.search.ajax': require_role(['student']); $student->researchSearchAjax(); break;

        // ✅ Chat (Student)
        case 'student.messages': require_role(['student']); $student->messagesPage(); break;
        case 'student.chat': require_role(['student']); $student->chatPage(); break;
        case 'student.chat.send.ajax': require_role(['student']); $student->sendChatAjax(); break;
        case 'student.chat.fetch.ajax': require_role(['student']); $student->fetchChatAjax(); break;


        // ---------- Teacher ----------
        case 'teacher.dashboard': require_role(['teacher']); $teacher->dashboard(); break;

        case 'teacher.research.create': require_role(['teacher']); $teacher->createResearchForm(); break;
        case 'teacher.research.store': require_role(['teacher']); $teacher->storeResearch(); break;

        case 'teacher.requests': require_role(['teacher']); $teacher->requestsPage(); break;
        case 'teacher.request.update.ajax': require_role(['teacher']); $teacher->updateRequestAjax(); break;

        case 'teacher.research.mine': require_role(['teacher']); $teacher->myResearchPosts(); break;
        case 'teacher.research.edit': require_role(['teacher']); $teacher->editResearchForm(); break;
        case 'teacher.research.update': require_role(['teacher']); $teacher->updateResearch(); break;
        case 'teacher.research.delete': require_role(['teacher']); $teacher->deleteResearch(); break;

        case 'teacher.update': require_role(['teacher']); $teacher->updateInfoForm(); break;
        case 'teacher.update.post': require_role(['teacher']); $teacher->updateInfo(); break;

        // ✅ Chat (Teacher)
        case 'teacher.groups': require_role(['teacher']); $teacher->groupsPage(); break;
        case 'teacher.groups.create': require_role(['teacher']); $teacher->createGroup(); break;

        case 'teacher.messages': require_role(['teacher']); $teacher->messagesPage(); break;
        case 'teacher.chat': require_role(['teacher']); $teacher->chatPage(); break;
        case 'teacher.chat.send.ajax': require_role(['teacher']); $teacher->sendChatAjax(); break;
        case 'teacher.chat.fetch.ajax': require_role(['teacher']); $teacher->fetchChatAjax(); break;


        // ---------- Teacher Internship Module ----------
        case 'teacher.internship.create': require_role(['teacher']); $teacher->createInternshipForm(); break;
        case 'teacher.internship.store':  require_role(['teacher']); $teacher->storeInternship(); break;
        case 'teacher.internship.list':   require_role(['teacher']); $teacher->internshipList(); break;

        case 'teacher.internship.edit':   require_role(['teacher']); $teacher->editInternshipForm(); break;
        case 'teacher.internship.update': require_role(['teacher']); $teacher->updateInternship(); break;
        case 'teacher.internship.delete': require_role(['teacher']); $teacher->deleteInternship(); break;

        case 'teacher.applicants': require_role(['teacher']); $teacher->applicants(); break;
        case 'teacher.applicant.update.ajax': require_role(['teacher']); $teacher->updateApplicantStatusAjax(); break;


        // ---------- Alumni ----------
        case 'alumni.dashboard': require_role(['alumni']); $alumni->dashboard(); break;
        case 'alumni.internship.create': require_role(['alumni']); $alumni->createInternshipForm(); break;
        case 'alumni.internship.store': require_role(['alumni']); $alumni->storeInternship(); break;
        case 'alumni.internship.list': require_role(['alumni']); $alumni->internshipList(); break;

        case 'alumni.internship.edit': require_role(['alumni']); $alumni->editInternshipForm(); break;
        case 'alumni.internship.update': require_role(['alumni']); $alumni->updateInternship(); break;
        case 'alumni.internship.delete': require_role(['alumni']); $alumni->deleteInternship(); break;

        case 'alumni.applicants': require_role(['alumni']); $alumni->applicants(); break;
        case 'alumni.applicant.update.ajax': require_role(['alumni']); $alumni->updateApplicantStatusAjax(); break;

        case 'alumni.update': require_role(['alumni']); $alumni->updateInfoForm(); break;
        case 'alumni.update.post': require_role(['alumni']); $alumni->updateInfo(); break;


        // ---------- Admin ----------
        case 'admin.dashboard': require_role(['admin']); $admin->dashboard(); break;

        case 'admin.users': require_role(['admin']); $admin->usersPage(); break;
        case 'admin.users.toggle': require_role(['admin']); $admin->toggleUserActive(); break;
         case 'admin.user.delete': require_role(['admin']); $admin->deleteUser(); break; 

        case 'admin.reg.requests': require_role(['admin']); $admin->registrationRequests(); break;
        case 'admin.reg.approve': require_role(['admin']); $admin->approveRegistration(); break;
        case 'admin.reg.deny': require_role(['admin']); $admin->denyRegistration(); break;

        default:
            view('common/NotFound', ['page' => $page]);
            break;
    }
}
