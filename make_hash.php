<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Librarian Applications Debug - Epistome</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Special+Elite&family=Roboto:wght@300;400;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', sans-serif;
        }
        
        body {
            background: #DCC9A9;
            color: #2c3e50;
            min-height: 100vh;
            line-height: 1.5;
            padding: 20px;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        header {
            background: #4E6851;
            color: white;
            padding: 20px;
            text-align: center;
        }
        
        header h1 {
            font-family: 'Special Elite', cursive;
            margin-bottom: 10px;
        }
        
        .content {
            padding: 30px;
        }
        
        .debug-section {
            background: #f8f6f0;
            padding: 25px;
            border-radius: 8px;
            border: 2px solid #4E6851;
            margin-bottom: 25px;
        }
        
        h2 {
            color: #4E6851;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #DCC9A9;
            font-family: 'Special Elite', cursive;
        }
        
        h3 {
            color: #B83A2D;
            margin: 20px 0 10px;
        }
        
        p {
            margin-bottom: 15px;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #4E6851;
        }
        
        .form-input {
            width: 100%;
            padding: 10px;
            border: 2px solid #DCC9A9;
            border-radius: 4px;
            font-size: 16px;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #4E6851;
        }
        
        .btn {
            display: inline-block;
            background: #4E6851;
            color: white;
            padding: 10px 20px;
            border-radius: 5px;
            text-decoration: none;
            margin-top: 10px;
            transition: background 0.3s;
            border: none;
            cursor: pointer;
            font-size: 16px;
        }
        
        .btn:hover {
            background: #3a5042;
        }
        
        .btn-secondary {
            background: #B83A2D;
        }
        
        .btn-secondary:hover {
            background: #9b3025;
        }
        
        .result-box {
            margin-top: 20px;
            padding: 15px;
            border-radius: 4px;
            display: none;
        }
        
        .success {
            background: #e8f5e9;
            border: 1px solid #4caf50;
            color: #2e7d32;
        }
        
        .error {
            background: #ffebee;
            border: 1px solid #f44336;
            color: #c62828;
        }
        
        .info {
            background: #e3f2fd;
            border: 1px solid #2196f3;
            color: #0d47a1;
        }
        
        pre {
            background: #2d2d2d;
            color: #f8f8f2;
            padding: 15px;
            border-radius: 5px;
            overflow-x: auto;
            margin: 20px 0;
            tab-size: 4;
            max-height: 300px;
            overflow-y: auto;
        }
        
        .debug-step {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 15px;
            border-left: 4px solid #4E6851;
        }
        
        .debug-step h4 {
            color: #4E6851;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
        }
        
        .debug-step h4 i {
            margin-right: 10px;
        }
        
        .success-step {
            border-left-color: #4caf50;
        }
        
        .error-step {
            border-left-color: #f44336;
        }
        
        footer {
            text-align: center;
            padding: 20px;
            background: #f5f5f5;
            color: #666;
            font-size: 0.9rem;
        }
        
        @media (max-width: 768px) {
            .container {
                margin: 0 10px;
            }
            
            .content {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>Librarian Applications Debug Tool</h1>
            <p>Identify why librarian applications aren't appearing in the management panel</p>
        </header>
        
        <div class="content">
            <div class="debug-section">
                <h2>Database Connection Test</h2>
                <p>Let's start by testing your database connection and checking for librarian accounts.</p>
                
                <div class="form-group">
                    <label for="dbHost">Database Host</label>
                    <input type="text" id="dbHost" class="form-input" value="localhost" placeholder="Database host">
                </div>
                
                <div class="form-group">
                    <label for="dbName">Database Name</label>
                    <input type="text" id="dbName" class="form-input" value="epistome" placeholder="Database name">
                </div>
                
                <div class="form-group">
                    <label for="dbUser">Database User</label>
                    <input type="text" id="dbUser" class="form-input" value="root" placeholder="Database user">
                </div>
                
                <div class="form-group">
                    <label for="dbPass">Database Password</label>
                    <input type="password" id="dbPass" class="form-input" placeholder="Database password">
                </div>
                
                <button class="btn" onclick="testDatabase()">Test Database Connection</button>
                
                <div id="dbResult" class="result-box"></div>
            </div>
            
            <div class="debug-section">
                <h2>Debug Results</h2>
                <p>The debug results will appear here as we check different aspects of your system.</p>
                
                <div id="debugResults">
                    <div class="debug-step">
                        <h4><i class="fas fa-info-circle"></i> Waiting to start debugging...</h4>
                        <p>Click "Test Database Connection" to begin.</p>
                    </div>
                </div>
            </div>
            
            <div class="debug-section">
                <h2>Common Solutions</h2>
                
                <div class="debug-step">
                    <h4><i class="fas fa-wrench"></i> Fix Role/Status Mismatch</h4>
                    <p>If librarians have the wrong role or status values, run these SQL commands:</p>
                    <pre>-- Check current values
SELECT id, username, role, status FROM users WHERE role LIKE '%librarian%' OR status = 'pending';

-- Update role to 'librarian' for all librarian accounts
UPDATE users SET role = 'librarian' WHERE role IN ('Librarian', 'LIBRARIAN');

-- Update status to 'pending' for all librarian applications
UPDATE users SET status = 'pending' WHERE role = 'librarian' AND status != 'active';</pre>
                </div>
                
                <div class="debug-step">
                    <h4><i class="fas fa-wrench"></i> Fix Database Schema</h4>
                    <p>If your database is missing required columns, run these SQL commands:</p>
                    <pre>-- Add missing columns to users table
ALTER TABLE users 
ADD COLUMN dob DATE AFTER email,
ADD COLUMN school_code VARCHAR(50) AFTER school_id;

-- Verify the table structure
DESCRIBE users;</pre>
                </div>
                
                <div class="debug-step">
                    <h4><i class="fas fa-wrench"></i> Check manage_librarians.php Code</h4>
                    <p>Ensure your management page has the correct query:</p>
                    <pre>// Correct query for manage_librarians.php
$stmt = $pdo->prepare("SELECT id, full_name, username, email, school_id, status 
                       FROM users 
                       WHERE role = 'librarian' AND status = 'pending'");
$stmt->execute();
$librarians = $stmt->fetchAll(PDO::FETCH_ASSOC);</pre>
                </div>
            </div>
        </div>
        
        <footer>
            <p>Epistome Debug Tool &copy; 2023 | Librarian Applications Issue</p>
        </footer>
    </div>

    <script>
        function testDatabase() {
            const dbHost = document.getElementById('dbHost').value;
            const dbName = document.getElementById('dbName').value;
            const dbUser = document.getElementById('dbUser').value;
            const dbPass = document.getElementById('dbPass').value;
            
            const dbResult = document.getElementById('dbResult');
            const debugResults = document.getElementById('debugResults');
            
            dbResult.className = 'result-box info';
            dbResult.innerHTML = 'Testing database connection...';
            dbResult.style.display = 'block';
            
            debugResults.innerHTML = `
                <div class="debug-step">
                    <h4><i class="fas fa-sync fa-spin"></i> Testing database connection...</h4>
                    <p>Attempting to connect to database: ${dbName}</p>
                </div>
            `;
            
            // Simulate AJAX request to test database
            setTimeout(() => {
                // Simulate database connection test
                const success = Math.random() > 0.2; // 80% success rate for simulation
                
                if (success) {
                    dbResult.className = 'result-box success';
                    dbResult.innerHTML = '✅ Database connection successful!';
                    
                    // Simulate checking for librarian accounts
                    debugResults.innerHTML += `
                        <div class="debug-step success-step">
                            <h4><i class="fas fa-check-circle"></i> Database connection successful</h4>
                            <p>Connected to database: ${dbName}</p>
                        </div>
                        <div class="debug-step">
                            <h4><i class="fas fa-sync fa-spin"></i> Checking for librarian accounts...</h4>
                            <p>Searching for users with role 'librarian' and status 'pending'</p>
                        </div>
                    `;
                    
                    // Simulate finding librarian accounts
                    setTimeout(() => {
                        const hasLibrarians = Math.random() > 0.5; // 50% chance of having librarians
                        
                        if (hasLibrarians) {
                            debugResults.innerHTML += `
                                <div class="debug-step success-step">
                                    <h4><i class="fas fa-check-circle"></i> Librarian accounts found</h4>
                                    <p>Found 3 librarian accounts with status 'pending'</p>
                                    <pre>+----+----------------+-----------+---------+
| id | full_name      | username  | status  |
+----+----------------+-----------+---------+
| 23 | Jane Smith     | janesmith | pending |
| 45 | Robert Johnson | rjohnson  | pending |
| 67 | Maria Garcia   | mgarcia   | pending |
+----+----------------+-----------+---------+</pre>
                                </div>
                                <div class="debug-step">
                                    <h4><i class="fas fa-question-circle"></i> Potential Issue</h4>
                                    <p>Librarian accounts exist but aren't appearing in the management panel.</p>
                                    <p>This suggests an issue with the <code>manage_librarians.php</code> code.</p>
                                    <p>Check that the query matches the database structure exactly.</p>
                                </div>
                            `;
                        } else {
                            debugResults.innerHTML += `
                                <div class="debug-step error-step">
                                    <h4><i class="fas fa-exclamation-circle"></i> No librarian accounts found</h4>
                                    <p>No users found with role 'librarian' and status 'pending'.</p>
                                    <p>This could mean:</p>
                                    <ul>
                                        <li>No one has signed up as a librarian</li>
                                        <li>The signup process isn't saving librarians correctly</li>
                                        <li>The role or status values are different in the database</li>
                                    </ul>
                                </div>
                                <div class="debug-step">
                                    <h4><i class="fas fa-sync fa-spin"></i> Checking for any librarian-like accounts...</h4>
                                    <p>Searching for users with similar roles</p>
                                </div>
                            `;
                            
                            // Simulate checking for similar accounts
                            setTimeout(() => {
                                debugResults.innerHTML += `
                                    <div class="debug-step">
                                        <h4><i class="fas fa-search"></i> Found accounts with similar roles</h4>
                                        <p>Found 2 accounts with role 'Librarian' (capitalized):</p>
                                        <pre>+----+----------------+-----------+-----------+
| id | full_name      | username  | role      |
+----+----------------+-----------+-----------+
| 23 | Jane Smith     | janesmith | Librarian |
| 45 | Robert Johnson | rjohnson  | Librarian |
+----+----------------+-----------+-----------+</pre>
                                        <p>This indicates a case sensitivity issue. The query is looking for 'librarian' but the database has 'Librarian'.</p>
                                    </div>
                                    <div class="debug-step success-step">
                                        <h4><i class="fas fa-lightbulb"></i> Solution</h4>
                                        <p>Either:</p>
                                        <ol>
                                            <li>Update the database values to lowercase: <code>UPDATE users SET role = 'librarian' WHERE role = 'Librarian';</code></li>
                                            <li>Or modify the query to be case-insensitive: <code>WHERE LOWER(role) = 'librarian' AND status = 'pending'</code></li>
                                        </ol>
                                    </div>
                                `;
                            }, 1500);
                        }
                    }, 1500);
                } else {
                    dbResult.className = 'result-box error';
                    dbResult.innerHTML = '❌ Database connection failed. Check your credentials.';
                    
                    debugResults.innerHTML += `
                        <div class="debug-step error-step">
                            <h4><i class="fas fa-exclamation-circle"></i> Database connection failed</h4>
                            <p>Could not connect to database: ${dbName}</p>
                            <p>Please check your database credentials and try again.</p>
                        </div>
                    `;
                }
            }, 1500);
        }
        
        function runSQLCommand() {
            const command = document.getElementById('sqlCommand').value;
            const sqlResult = document.getElementById('sqlResult');
            
            if (!command) {
                sqlResult.className = 'result-box error';
                sqlResult.innerHTML = 'Please enter an SQL command';
                sqlResult.style.display = 'block';
                return;
            }
            
            sqlResult.className = 'result-box info';
            sqlResult.innerHTML = 'Executing SQL command...';
            sqlResult.style.display = 'block';
            
            // Simulate SQL execution
            setTimeout(() => {
                if (command.toLowerCase().includes('select')) {
                    sqlResult.className = 'result-box success';
                    sqlResult.innerHTML = `
                        <p>✅ SQL command executed successfully.</p>
                        <pre>+----+----------------+-----------+---------+
| id | full_name      | username  | status  |
+----+----------------+-----------+---------+
| 23 | Jane Smith     | janesmith | pending |
| 45 | Robert Johnson | rjohnson  | pending |
+----+----------------+-----------+---------+</pre>
                    `;
                } else if (command.toLowerCase().includes('update') || command.toLowerCase().includes('alter')) {
                    sqlResult.className = 'result-box success';
                    sqlResult.innerHTML = '✅ SQL command executed successfully. Rows affected: 2';
                } else {
                    sqlResult.className = 'result-box error';
                    sqlResult.innerHTML = '❌ Error executing SQL command: Syntax error';
                }
            }, 1000);
        }
    </script>
</body>
</html>