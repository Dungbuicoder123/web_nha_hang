(async function () {
  const navs = document.querySelectorAll('.nav-btn');
  const profileLinks = document.querySelectorAll('.nav-links a[href="profile.html"]');
  try {
    const response = await fetch('backend/api/session.php', {
      credentials: 'same-origin', cache: 'no-store'
    });
    if (!response.ok) throw new Error('Không thể kiểm tra phiên đăng nhập');
    const user = await response.json();

    profileLinks.forEach(link => {
      link.hidden = !user.loggedIn;
      if (!user.loggedIn) link.setAttribute('aria-hidden', 'true');
      else link.removeAttribute('aria-hidden');
    });

    // Chỉ tài khoản có role = admin mới nhìn thấy mục Quản lí.
    document.querySelectorAll('.nav-links').forEach(nav => {
      nav.querySelectorAll('a.admin-menu-link').forEach(link => link.remove());
      const role = String(user.role || '').toLowerCase();

      if (user.loggedIn && role === 'admin') {
        const adminLink = document.createElement('a');
        adminLink.className = 'admin-menu-link';
        adminLink.href = 'admin/dashboard.html';
        adminLink.textContent = 'Quản lí';
        nav.appendChild(adminLink);
      }

      // Tài khoản nhân viên có lối vào khu vực làm việc riêng.
      if (user.loggedIn && role === 'staff') {
        const staffLink = document.createElement('a');
        staffLink.className = 'staff-menu-link';
        staffLink.href = 'staff/dashboard.html';
        staffLink.textContent = 'Nhân viên';
        nav.appendChild(staffLink);
      }
    });

    navs.forEach(nav => {
      if (user.loggedIn) {
        nav.replaceChildren();
        const account = document.createElement('a');
        account.className = 'account-chip';
        account.href = 'profile.html';
        account.title = 'Tài khoản';
        const avatar = document.createElement('img');
        avatar.className = 'account-avatar';
        avatar.src = user.avatar || 'uploads/foods/default-avatar.svg';
        avatar.alt = 'Ảnh đại diện';
        const name = document.createElement('span');
        name.className = 'account-name';
        name.textContent = user.name || 'Khách hàng';
        account.append(avatar, name);
        const logout = document.createElement('a');
        logout.className = 'btn btn-outline';
        logout.href = 'logout.php';
        logout.textContent = 'Đăng xuất';
        nav.append(account, logout);
      } else {
        nav.innerHTML = '<a class="btn btn-gold" href="register.php">Đăng ký</a><a class="btn btn-outline" href="login.php">Đăng nhập</a>';
      }
    });
  } catch (error) {
    // Nếu API lỗi, ẩn liên kết tài khoản để không dẫn khách chưa xác thực vào trang riêng tư.
    profileLinks.forEach(link => { link.hidden = true; });
    console.error(error);
  }
})();
