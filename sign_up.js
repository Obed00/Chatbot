document.addEventListener('DOMContentLoaded', function() {
    // Toggle password visibility
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    togglePassword.addEventListener('click', function() {
        const type = passwordInput.type === 'password' ? 'text' : 'password';
        passwordInput.type = type;
        this.classList.toggle('fa-eye-slash');
    });

    const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
    const confirmPasswordInput = document.getElementById('confirmPassword');
    toggleConfirmPassword.addEventListener('click', function() {
        const type = confirmPasswordInput.type === 'password' ? 'text' : 'password';
        confirmPasswordInput.type = type;
        this.classList.toggle('fa-eye-slash');
    });

    // Role selection toggle
    const studentRole = document.getElementById('studentRole');
    const lecturerRole = document.getElementById('lecturerRole');
    const studentFields = document.getElementById('studentFields');
    const lecturerFields = document.getElementById('lecturerFields');

    function toggleFields() {
        if (studentRole.checked) {
            studentFields.classList.remove('hidden');
            lecturerFields.classList.add('hidden');
            document.getElementById('studentId').required = true;
            document.getElementById('program').required = true;
            document.getElementById('level').required = true;
            document.getElementById('lecturerId').required = false;
        } else {
            studentFields.classList.add('hidden');
            lecturerFields.classList.remove('hidden');
            document.getElementById('lecturerId').required = true;
            document.getElementById('studentId').required = false;
            document.getElementById('program').required = false;
            document.getElementById('level').required = false;
        }
    }

    // Initial setup
    toggleFields();
    studentRole.addEventListener('change', toggleFields);
    lecturerRole.addEventListener('change', toggleFields);

    // Form submission
    document.getElementById('signupForm').addEventListener('submit', function(e) {
        e.preventDefault();

        const form = e.target;
        const formData = new FormData(form);

        fetch('sign_up.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                alert('Account created successfully! Redirecting to welcome page...');
                setTimeout(function() {
                    window.location.href = 'welcome.html';
                }, 1000);
            } else {
                alert(data.message);
            }
        })
        .catch(() => alert('An error occurred. Please try again.'));
    });
});