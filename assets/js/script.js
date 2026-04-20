// Form Validation
document.addEventListener('DOMContentLoaded', function() {
    // Registration form validation
    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
            }
            
            if (password.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long!');
            }
        });
    }
    
    // Login form validation
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', function(e) {
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            
            if (!email || !password) {
                e.preventDefault();
                alert('Please fill in all fields!');
            }
        });
    }
    
    // Booking form validation
    const bookingForm = document.getElementById('bookingForm');
    if (bookingForm) {
        bookingForm.addEventListener('submit', function(e) {
            const pickupDate = new Date(document.getElementById('pickup_date').value);
            const returnDate = new Date(document.getElementById('return_date').value);
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            
            if (pickupDate < today) {
                e.preventDefault();
                alert('Pickup date cannot be in the past!');
                return;
            }
            
            if (returnDate <= pickupDate) {
                e.preventDefault();
                alert('Return date must be after pickup date!');
                return;
            }
        });
    }
    
    // Auto-hide alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            alert.style.transition = 'opacity 1s';
            alert.style.opacity = '0';
            setTimeout(function() {
                alert.remove();
            }, 1000);
        }, 5000);
    });
    
    // Add smooth scrolling to all links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            document.querySelector(this.getAttribute('href')).scrollIntoView({
                behavior: 'smooth'
            });
        });
    });
    
    // Initialize tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Image preview for file upload
    const imageUpload = document.getElementById('vehicle_image');
    if (imageUpload) {
        imageUpload.addEventListener('change', function(e) {
            const file = e.target.files[0];
            const reader = new FileReader();
            
            reader.onload = function(e) {
                const preview = document.getElementById('imagePreview');
                if (preview) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
            }
            
            if (file) {
                reader.readAsDataURL(file);
            }
        });
    }
});

// Mobile menu toggle
document.addEventListener('click', function(e) {
    if (e.target.closest('.navbar-toggler')) {
        document.querySelector('.navbar-collapse').classList.toggle('show');
    }
});

// Back to top button
const backToTop = document.createElement('button');
backToTop.innerHTML = '<i class="fas fa-arrow-up"></i>';
backToTop.className = 'btn btn-primary back-to-top';
backToTop.style.cssText = `
    position: fixed;
    bottom: 30px;
    right: 30px;
    display: none;
    z-index: 99;
    border-radius: 50%;
    width: 50px;
    height: 50px;
    padding: 0;
`;

document.body.appendChild(backToTop);

window.addEventListener('scroll', function() {
    if (window.pageYOffset > 300) {
        backToTop.style.display = 'block';
    } else {
        backToTop.style.display = 'none';
    }
});

backToTop.addEventListener('click', function() {
    window.scrollTo({
        top: 0,
        behavior: 'smooth'
    });
});

// Loading spinner
function showLoader() {
    const loader = document.createElement('div');
    loader.className = 'loader';
    loader.innerHTML = '<div class="spinner"></div>';
    loader.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(255,255,255,0.8);
        display: flex;
        justify-content: center;
        align-items: center;
        z-index: 9999;
    `;
    document.body.appendChild(loader);
}

function hideLoader() {
    const loader = document.querySelector('.loader');
    if (loader) {
        loader.remove();
    }
}

// AJAX functions
function fetchBookings() {
    showLoader();
    fetch('api/get_bookings.php')
        .then(response => response.json())
        .then(data => {
            // Update bookings table
            updateBookingsTable(data);
            hideLoader();
        })
        .catch(error => {
            console.error('Error:', error);
            hideLoader();
        });
}

function updateBookingsTable(bookings) {
    const tableBody = document.getElementById('bookingsTableBody');
    if (tableBody) {
        tableBody.innerHTML = '';
        bookings.forEach(booking => {
            const row = document.createElement('tr');
            row.innerHTML = `
                <td>${booking.id}</td>
                <td>${booking.vehicle_name}</td>
                <td>${booking.pickup_date}</td>
                <td>${booking.return_date}</td>
                <td>$${booking.total_price}</td>
                <td><span class="badge bg-${booking.status}">${booking.status}</span></td>
            `;
            tableBody.appendChild(row);
        });
    }
}

// Date picker enhancements
document.querySelectorAll('input[type="date"]').forEach(input => {
    input.addEventListener('change', function() {
        const minDate = this.min;
        if (minDate && this.value < minDate) {
            this.value = minDate;
        }
    });
});

// Phone number formatting for Nepal format (+977-XXXXXXXXXX)
const phoneInput = document.getElementById('phone');
if (phoneInput) {
    phoneInput.addEventListener('input', function(e) {
        // Remove all non-digit characters
        let digits = e.target.value.replace(/\D/g, '');
        
        // If user tries to type country code, remove it (we'll add it automatically)
        if (digits.startsWith('977')) {
            digits = digits.substring(3);
        }
        
        // Limit to 10 digits (Nepal mobile numbers are 10 digits)
        digits = digits.substring(0, 10);
        
        // Format as +977-XXXXXXXXXX
        if (digits.length > 0) {
            e.target.value = '+977-' + digits;
        } else {
            e.target.value = '';
        }
    });

    // Format on blur (when user leaves the field)
    phoneInput.addEventListener('blur', function(e) {
        let digits = e.target.value.replace(/\D/g, '');
        
        if (digits.startsWith('977')) {
            digits = digits.substring(3);
        }
        if (digits.length > 0) {
            e.target.value = '+977-' + digits;
            
            if (digits.length !== 10) {
                console.log('Phone number should be 10 digits');
            }
        }
    });

    // Optional: Add a validation function for form submit
    const form = phoneInput.closest('form');
    if (form) {
        form.addEventListener('submit', function(e) {
            let phoneValue = phoneInput.value;
            let digits = phoneValue.replace(/\D/g, '');
            
            // Check if it starts with 977 and has total 13 digits (977 + 10)
            if (!phoneValue.startsWith('+977-')) {
                e.preventDefault();
                alert('Phone number must start with +977-');
                return;
            }
            
            // Extract the digits after +977-
            let numberPart = digits.substring(3); // Remove 977
            if (numberPart.length !== 10) {
                e.preventDefault();
                alert('Please enter a valid 10-digit phone number');
            }
        });
    }
}

// Price formatting
document.querySelectorAll('.price').forEach(price => {
    const value = parseFloat(price.textContent);
    if (!isNaN(value)) {
        price.textContent = 'Rs.' + value.toFixed(2);
    }
});

// Search functionality
const searchInput = document.getElementById('searchInput');
if (searchInput) {
    searchInput.addEventListener('keyup', function() {
        const searchTerm = this.value.toLowerCase();
        const rows = document.querySelectorAll('tbody tr');
        
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            if (text.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    });
}

// Print functionality
document.getElementById('printBtn')?.addEventListener('click', function() {
    window.print();
});

// Export to CSV
document.getElementById('exportBtn')?.addEventListener('click', function() {
    const rows = document.querySelectorAll('table tr');
    const csv = [];
    
    rows.forEach(row => {
        const rowData = [];
        row.querySelectorAll('td, th').forEach(cell => {
            rowData.push(cell.textContent);
        });
        csv.push(rowData.join(','));
    });
    
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'export.csv';
    a.click();
});