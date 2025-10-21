<div class="sidebar-footer">
    <div class="user-account" onclick="toggleUserMenu()">
        <div class="user-avatar-sidebar"><?php echo $initials; ?></div>
        <div class="user-info-sidebar">
            <h4><?php echo htmlspecialchars($user['name']); ?></h4>
            <span><?php echo str_replace('_', ' ', $user['role']); ?></span>
        </div>
        <i class="fas fa-chevron-up" id="user-chevron"></i>
    </div>

    <div class="user-menu" id="user-menu">
        <a href="profile_setting.php" class="user-menu-item">
            <i class="fas fa-user"></i>
            Profile Settings
        </a>
        <div class="user-menu-divider"></div>
        <style>
            #logoutPopup {
                display: none;
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.5);
                z-index: 9999;
                align-items: center;
                justify-content: center;
            }

            .popup-content {
                background: white;
                padding: 40px;
                border-radius: 12px;
                text-align: center;
                max-width: 400px;
                width: 90%;
                box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
                animation: slideDown 0.3s ease;
            }

            @keyframes slideDown {
                from {
                    transform: translateY(-50px);
                    opacity: 0;
                }

                to {
                    transform: translateY(0);
                    opacity: 1;
                }
            }

            .popup-content h3 {
                margin: 0 0 10px;
                font-size: 24px;
                color: #333;
                font-weight: 600;
            }

            .popup-content p {
                margin: 0 0 30px;
                color: #999;
                font-size: 15px;
            }

            .popup-buttons {
                display: flex;
                gap: 10px;
                justify-content: center;
            }

            .popup-btn {
                padding: 12px 30px;
                border: none;
                border-radius: 6px;
                cursor: pointer;
                font-size: 15px;
                font-weight: 500;
                transition: all 0.3s ease;
            }

            .btn-cancel {
                background: #f0f0f0;
                color: #666;
            }

            .btn-cancel:hover {
                background: #e0e0e0;
            }

            .btn-logout {
                background: #E53935;
                color: white;
            }

            .btn-logout:hover {
                background: #D32F2F;
            }
        </style>

        <a href="#" class="user-menu-item logout-item"
            onclick="event.preventDefault(); document.getElementById('logoutPopup').style.display='flex';">
            <i class="fas fa-sign-out-alt"></i>
            Logout
        </a>

        <!-- Popup Logout -->
        <div id="logoutPopup">
            <div class="popup-content">
                    <img src="icons/danger.png" alt="Danger Icon" style="width:80px; height:80px;">
                <h3>Ingin Logout?</h3>
                <p>Apakah anda serius ingin logout?</p>
                <div class="popup-buttons">
                    <button class="popup-btn btn-cancel"
                        onclick="document.getElementById('logoutPopup').style.display='none'">Tidak, Tetap disini!</button>
                    <button class="popup-btn btn-logout" onclick="window.location.href='logout.php'">Ya!</button>
                </div>
            </div>
        </div>

        <script>
            // Tutup popup kalau klik di luar
            document.getElementById('logoutPopup').onclick = function (e) {
                if (e.target.id == 'logoutPopup') {
                    this.style.display = 'none';
                }
            }
        </script>

    </div>
</div>
</div>