<?php
// upload_invoice_pdf.php - صفحه آپلود نامحدود فاکتورهای PDF
session_start();
require "config.php";

// بررسی دسترسی
if (!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"], ["technician", "admin"])) {
    header("Location: login.php");
    exit;
}

$dashboard_link = $_SESSION["role"] === "admin" ? "admin_dashboard.php" : "technician_dashboard.php";
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>آپلود فاکتورهای PDF</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');
        
        body {
            font-family: 'Vazirmatn', sans-serif;
            background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
            min-height: 100vh;
            padding: 2rem;
        }

        .upload-container {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            border-radius: 1.5rem;
            padding: 2.5rem;
            box-shadow: 0 20px 40px rgba(245, 158, 11, 0.15);
        }

        h1 {
            text-align: center;
            font-weight: 900;
            font-size: 2rem;
            margin-bottom: 2rem;
            background: linear-gradient(90deg, #f59e0b, #d97706);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .drop-zone {
            border: 3px dashed #f59e0b;
            border-radius: 1rem;
            padding: 3rem;
            text-align: center;
            background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
        }

        .drop-zone.dragover {
            background: linear-gradient(135deg, #fed7aa 0%, #fdba74 100%);
            border-color: #d97706;
            transform: scale(1.02);
        }

        .drop-zone-icon {
            font-size: 4rem;
            color: #f59e0b;
            margin-bottom: 1rem;
        }

        .file-list {
            margin-top: 2rem;
            display: none;
            max-height: 400px;
            overflow-y: auto;
        }

        .file-list.active {
            display: block;
        }

        .file-item {
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 0.75rem;
            padding: 1rem;
            margin-bottom: 0.75rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s ease;
        }

        .file-item:hover {
            border-color: #f59e0b;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2);
        }

        .file-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .file-icon {
            font-size: 2rem;
            color: #ef4444;
        }

        .file-name {
            font-weight: 700;
            color: #1e293b;
        }

        .file-size {
            font-size: 0.85rem;
            color: #64748b;
        }

        .remove-file-btn {
            background: linear-gradient(135deg, #fee2e2 0%, #fca5a5 100%);
            color: #991b1b;
            border: none;
            border-radius: 0.5rem;
            padding: 0.5rem 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .remove-file-btn:hover {
            background: linear-gradient(135deg, #fca5a5 0%, #f87171 100%);
            transform: translateY(-2px);
        }

        .process-btn {
            background: linear-gradient(90deg, #f59e0b, #d97706);
            color: white;
            padding: 1rem 2rem;
            border: none;
            border-radius: 1rem;
            font-weight: 900;
            font-size: 1.1rem;
            cursor: pointer;
            width: 100%;
            margin-top: 2rem;
            box-shadow: 0 8px 20px rgba(245, 158, 11, 0.4);
            transition: all 0.3s ease;
            display: none;
        }

        .process-btn.active {
            display: block;
        }

        .process-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 28px rgba(245, 158, 11, 0.5);
        }

        .process-btn:disabled {
            background: linear-gradient(90deg, #9ca3af, #6b7280);
            cursor: not-allowed;
            transform: none;
        }

        .progress-container {
            margin-top: 2rem;
            display: none;
        }

        .progress-container.active {
            display: block;
        }

        .progress-bar-wrapper {
            background: #e2e8f0;
            border-radius: 1rem;
            height: 2.5rem;
            overflow: hidden;
            position: relative;
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .progress-bar {
            background: linear-gradient(90deg, #10b981, #059669);
            height: 100%;
            width: 0%;
            transition: width 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 900;
            font-size: 0.9rem;
        }

        .progress-status {
            margin-top: 1rem;
            text-align: center;
            font-weight: 700;
            color: #0c4a6e;
            font-size: 1rem;
        }

        .results-container {
            margin-top: 2rem;
            display: none;
        }

        .results-container.active {
            display: block;
        }

        .result-success {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            border: 2px solid #10b981;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .result-error {
            background: linear-gradient(135deg, #fee2e2 0%, #fca5a5 100%);
            border: 2px solid #ef4444;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .result-warning {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border: 2px solid #f59e0b;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .result-title {
            font-weight: 900;
            font-size: 1.3rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .result-success .result-title {
            color: #065f46;
        }

        .result-error .result-title {
            color: #991b1b;
        }

        .result-warning .result-title {
            color: #92400e;
        }

        .result-list {
            list-style: none;
            padding: 0;
        }

        .result-item {
            padding: 0.75rem;
            background: rgba(255, 255, 255, 0.7);
            border-radius: 0.5rem;
            margin-bottom: 0.5rem;
            font-weight: 600;
        }

        .result-success .result-item {
            color: #065f46;
        }

        .result-error .result-item {
            color: #991b1b;
        }

        .result-warning .result-item {
            color: #92400e;
        }

        .result-stats {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            border: 2px solid #3b82f6;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-top: 1.5rem;
            text-align: center;
        }

        .result-stats-row {
            display: flex;
            justify-content: space-around;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .stat-item {
            flex: 1;
            min-width: 150px;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 900;
            color: #1e40af;
        }

        .stat-label {
            font-size: 0.9rem;
            font-weight: 600;
            color: #1e40af;
            margin-top: 0.25rem;
        }

        .back-btn {
            background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 1rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 700;
            transition: all 0.3s ease;
            margin-bottom: 2rem;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(107, 114, 128, 0.3);
        }

        .info-box {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            border: 2px solid #3b82f6;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .info-box-title {
            font-weight: 900;
            color: #1e40af;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-box-list {
            list-style: none;
            padding: 0;
        }

        .info-box-list li {
            padding: 0.5rem 0;
            color: #1e40af;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-box-list li i {
            color: #3b82f6;
        }

        .file-count-badge {
            position: fixed;
            top: 2rem;
            left: 2rem;
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 1rem;
            font-weight: 900;
            font-size: 1.1rem;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.4);
            z-index: 1000;
            display: none;
        }

        .file-count-badge.active {
            display: block;
        }

        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }

            .upload-container {
                padding: 1.5rem;
            }

            h1 {
                font-size: 1.5rem;
            }

            .drop-zone {
                padding: 2rem 1rem;
            }

            .drop-zone-icon {
                font-size: 3rem;
            }

            .file-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.75rem;
            }

            .result-stats-row {
                flex-direction: column;
            }

            .file-count-badge {
                top: 1rem;
                left: 1rem;
                font-size: 0.9rem;
                padding: 0.5rem 1rem;
            }
        }
    </style>
</head>
<body>
    <div class="file-count-badge" id="fileCountBadge">
        <i class="fas fa-file-pdf"></i>
        <span id="fileCountText">0 فایل</span>
    </div>

    <div class="upload-container">
        <a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-btn">
            <i class="fas fa-arrow-right"></i>
            بازگشت به داشبورد
        </a>

        <h1>
            <i class="fas fa-file-pdf"></i>
            آپلود خودکار فاکتورهای PDF
        </h1>

        <div class="info-box">
            <div class="info-box-title">
                <i class="fas fa-info-circle"></i>
                راهنمای استفاده
            </div>
            <ul class="info-box-list">
                <li><i class="fas fa-check"></i> تعداد فایل‌ها نامحدود است</li>
                <li><i class="fas fa-check"></i> هر فایل باید حداکثر 5 مگابایت باشد</li>
                <li><i class="fas fa-check"></i> پردازش موازی برای سرعت بالا</li>
                <li><i class="fas fa-check"></i> مبالغ از ریال به تومان تبدیل می‌شوند</li>
                <li><i class="fas fa-check"></i> سندهای تکراری بروزرسانی می‌شوند</li>
                <li><i class="fas fa-check"></i> گزارش کامل بعد از پردازش نمایش داده می‌شود</li>
            </ul>
        </div>

        <div class="drop-zone" id="dropZone">
            <div class="drop-zone-icon">
                <i class="fas fa-cloud-upload-alt"></i>
            </div>
            <h2 style="font-weight: 800; color: #92400e; margin-bottom: 0.5rem;">
                فایل‌ها را اینجا بکشید یا کلیک کنید
            </h2>
            <p style="color: #64748b; font-weight: 600;">
                تعداد نامحدود فایل PDF (هر کدام حداکثر 5MB)
            </p>
            <input type="file" id="fileInput" accept=".pdf" multiple style="display: none;" />
        </div>

        <div class="file-list" id="fileList"></div>

        <button class="process-btn" id="processBtn">
            <i class="fas fa-magic"></i>
            شروع پردازش و ثبت خودکار
        </button>

        <div class="progress-container" id="progressContainer">
            <div class="progress-bar-wrapper">
                <div class="progress-bar" id="progressBar">0%</div>
            </div>
            <div class="progress-status" id="progressStatus">
                در حال آماده‌سازی...
            </div>
        </div>

        <div class="results-container" id="resultsContainer"></div>
    </div>

    <script>
        const dropZone = document.getElementById('dropZone');
        const fileInput = document.getElementById('fileInput');
        const fileList = document.getElementById('fileList');
        const processBtn = document.getElementById('processBtn');
        const progressContainer = document.getElementById('progressContainer');
        const progressBar = document.getElementById('progressBar');
        const progressStatus = document.getElementById('progressStatus');
        const resultsContainer = document.getElementById('resultsContainer');
        const fileCountBadge = document.getElementById('fileCountBadge');
        const fileCountText = document.getElementById('fileCountText');

        let selectedFiles = [];
        const maxFileSize = 5 * 1024 * 1024; // 5MB
        const parallelLimit = 3; // پردازش 3 فایل همزمان

        // کلیک روی Drop Zone
        dropZone.addEventListener('click', () => {
            fileInput.click();
        });

        // Drag & Drop
        dropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropZone.classList.add('dragover');
        });

        dropZone.addEventListener('dragleave', () => {
            dropZone.classList.remove('dragover');
        });

        dropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropZone.classList.remove('dragover');
            handleFiles(e.dataTransfer.files);
        });

        // انتخاب فایل
        fileInput.addEventListener('change', (e) => {
            handleFiles(e.target.files);
        });

        function handleFiles(files) {
            const validFiles = Array.from(files).filter(file => {
                if (file.type !== 'application/pdf') {
                    alert(`فایل ${file.name} یک PDF نیست!`);
                    return false;
                }
                if (file.size > maxFileSize) {
                    alert(`فایل ${file.name} بیشتر از 5MB است!`);
                    return false;
                }
                // چک نکنیم که قبلاً اضافه نشده باشد
                if (selectedFiles.some(f => f.name === file.name && f.size === file.size)) {
                    alert(`فایل ${file.name} قبلاً اضافه شده است!`);
                    return false;
                }
                return true;
            });

            selectedFiles = [...selectedFiles, ...validFiles];
            renderFileList();
            updateFileCount();
        }

        function updateFileCount() {
            if (selectedFiles.length > 0) {
                fileCountBadge.classList.add('active');
                fileCountText.textContent = `${selectedFiles.length} فایل`;
            } else {
                fileCountBadge.classList.remove('active');
            }
        }

        function renderFileList() {
            if (selectedFiles.length === 0) {
                fileList.classList.remove('active');
                processBtn.classList.remove('active');
                fileList.innerHTML = '';
                return;
            }

            fileList.classList.add('active');
            processBtn.classList.add('active');

            fileList.innerHTML = selectedFiles.map((file, index) => `
                <div class="file-item">
                    <div class="file-info">
                        <i class="fas fa-file-pdf file-icon"></i>
                        <div>
                            <div class="file-name">${file.name}</div>
                            <div class="file-size">${formatFileSize(file.size)}</div>
                        </div>
                    </div>
                    <button class="remove-file-btn" onclick="removeFile(${index})">
                        <i class="fas fa-times"></i> حذف
                    </button>
                </div>
            `).join('');
        }

        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
        }

        window.removeFile = function(index) {
            selectedFiles.splice(index, 1);
            renderFileList();
            updateFileCount();
        };

        // پردازش موازی فایل‌ها
        processBtn.addEventListener('click', async () => {
            if (selectedFiles.length === 0) return;

            processBtn.disabled = true;
            processBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> در حال پردازش...';
            progressContainer.classList.add('active');
            resultsContainer.classList.remove('active');

            const results = {
                success: [],
                errors: [],
                updated: [],
                total: selectedFiles.length,
                processed: 0,
                startTime: Date.now()
            };

            // پردازش موازی با محدودیت همزمانی
            for (let i = 0; i < selectedFiles.length; i += parallelLimit) {
                const batch = selectedFiles.slice(i, i + parallelLimit);
                const promises = batch.map(file => processFile(file));
                
                const batchResults = await Promise.allSettled(promises);
                
                batchResults.forEach((result, idx) => {
                    const file = batch[idx];
                    results.processed++;
                    
                    const progress = Math.round((results.processed / results.total) * 100);
                    progressBar.style.width = progress + '%';
                    progressBar.textContent = progress + '%';
                    progressStatus.textContent = `پردازش شده: ${results.processed} از ${results.total}`;
                    
                    if (result.status === 'fulfilled' && result.value.success) {
                        if (result.value.updated) {
                            results.updated.push({
                                fileName: file.name,
                                documentNumber: result.value.documentNumber,
                                customerName: result.value.customerName
                            });
                        } else {
                            results.success.push({
                                fileName: file.name,
                                documentNumber: result.value.documentNumber,
                                customerName: result.value.customerName
                            });
                        }
                    } else {
                        const error = result.status === 'fulfilled' ? result.value.error : result.reason.message;
                        results.errors.push({
                            fileName: file.name,
                            error: error || 'خطای ناشناخته'
                        });
                    }
                });
            }

            const totalTime = Math.round((Date.now() - results.startTime) / 1000);
            displayResults(results, totalTime);

            processBtn.disabled = false;
            processBtn.innerHTML = '<i class="fas fa-magic"></i> شروع پردازش و ثبت خودکار';
            selectedFiles = [];
            renderFileList();
            updateFileCount();
            fileInput.value = '';
        });

        async function processFile(file) {
            const formData = new FormData();
            formData.append('pdf_file', file);

            const response = await fetch('process_invoice_pdf.php', {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error('خطا در ارتباط با سرور');
            }

            return await response.json();
        }

        function displayResults(results, totalTime) {
            progressContainer.classList.remove('active');
            resultsContainer.classList.add('active');

            let html = '';

            // موفق
            if (results.success.length > 0) {
                html += `
                    <div class="result-success">
                        <div class="result-title">
                            <i class="fas fa-check-circle"></i>
                            ثبت موفق (${results.success.length} فاکتور)
                        </div>
                        <ul class="result-list">
                            ${results.success.map(item => `
                                <li class="result-item">
                                    <i class="fas fa-file-invoice"></i>
                                    سند ${item.documentNumber} - ${item.customerName}
                                </li>
                            `).join('')}
                        </ul>
                    </div>
                `;
            }

            // بروزرسانی شده
            if (results.updated.length > 0) {
                html += `
                    <div class="result-warning">
                        <div class="result-title">
                            <i class="fas fa-sync-alt"></i>
                            بروزرسانی شده (${results.updated.length} فاکتور)
                        </div>
                        <ul class="result-list">
                            ${results.updated.map(item => `
                                <li class="result-item">
                                    <i class="fas fa-edit"></i>
                                    سند ${item.documentNumber} - ${item.customerName} (بروزرسانی شد)
                                </li>
                            `).join('')}
                        </ul>
                    </div>
                `;
            }

            // خطا
            if (results.errors.length > 0) {
                html += `
                    <div class="result-error">
                        <div class="result-title">
                            <i class="fas fa-exclamation-circle"></i>
                            خطا (${results.errors.length} فاکتور)
                        </div>
                        <ul class="result-list">
                            ${results.errors.map(item => `
                                <li class="result-item">
                                    <i class="fas fa-times"></i>
                                    ${item.fileName}: ${item.error}
                                </li>
                            `).join('')}
                        </ul>
                    </div>
                `;
            }

            // آمار
            html += `
                <div class="result-stats">
                    <div class="result-stats-row">
                        <div class="stat-item">
                            <div class="stat-value">${results.total}</div>
                            <div class="stat-label">کل فایل‌ها</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value" style="color: #059669;">${results.success.length}</div>
                            <div class="stat-label" style="color: #059669;">ثبت جدید</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value" style="color: #d97706;">${results.updated.length}</div>
                            <div class="stat-label" style="color: #d97706;">بروزرسانی</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value" style="color: #dc2626;">${results.errors.length}</div>
                            <div class="stat-label" style="color: #dc2626;">خطا</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value">${totalTime}s</div>
                            <div class="stat-label">زمان کل</div>
                        </div>
                    </div>
                </div>
            `;

            resultsContainer.innerHTML = html;
        }
    </script>
</body>
</html>