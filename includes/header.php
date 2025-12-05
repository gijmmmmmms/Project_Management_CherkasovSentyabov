<header class="header">
  <div class="container header-container">
    <a href="/" class="logo">
      <span class="logo-icon">📊</span>
      <span>TaskMaster</span>
    </a>
    
    <nav class="nav">
      <a href="dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">Главная</a>
      <a href="projects.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'projects.php' ? 'active' : '' ?>">Проекты</a>
      <a href="tasks.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'tasks.php' ? 'active' : '' ?>">Задачи</a>
    </nav>
    
    <div class="user-menu">
      <a href="profile.php" class="btn btn-text">
        <span>Профиль</span>
      </a>
      <a href="logout.php" class="logout-btn">
        <i class="fas fa-sign-out-alt"></i> Выйти
      </a>
    </div>
  </div>
</header>