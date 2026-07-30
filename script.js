const toggle = document.getElementById('mobileToggle');
const menu = document.getElementById('mobileMenu');
const topBtn = document.getElementById('topBtn');

if (toggle && menu) {
  toggle.addEventListener('click', () => {
    toggle.classList.toggle('active');
    menu.classList.toggle('open');
  });

  menu.querySelectorAll('a').forEach(link => {
    link.addEventListener('click', () => {
      toggle.classList.remove('active');
      menu.classList.remove('open');
    });
  });
}

if (topBtn) {
  window.addEventListener('scroll', () => {
    topBtn.classList.toggle('show', window.scrollY > 400);
  });

  topBtn.addEventListener('click', () => {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
}

const courseButtons = document.querySelectorAll('.razorpay-btn');
if (courseButtons.length > 0) {
  courseButtons.forEach(button => {
    button.addEventListener('click', event => {
      // event.preventDefault();
      const amount = Number(button.dataset.amount) * 100;
      const course = button.dataset.course || 'Training Course';

      const options = {
        key: 'rzp_test_1234567890abcdef',
        amount: amount,
        currency: 'INR',
        name: 'Disha Infotech Solutions',
        description: course,
        image: 'images/disha_logo.png',
        handler: function (response) {
          window.alert(`Payment successful for ${course}. Payment ID: ${response.razorpay_payment_id}`);
        },
        prefill: {
          name: '',
          email: ''
        },
        theme: {
          color: '#2563eb'
        }
      };

      const razorpay = new Razorpay(options);
      razorpay.open();
    });
  });
}

