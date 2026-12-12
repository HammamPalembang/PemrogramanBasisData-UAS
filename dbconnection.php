<?php
class DatabaseException extends Exception {}

class DBResult
{
    public bool $success;
    public array $rows;
    public string $message;

    public function __construct(bool $success, array $rows = [], string $message = "")
    {
        $this->success = $success;
        $this->rows    = $rows;
        $this->message = $message;
    }
}

class DBconnection
{
    private string $host     = "localhost";
    private int    $port     = 3306;
    private string $dbname   = "proyek_pbd";
    private string $username = "root";
    private string $password = "";
    private ?mysqli $dbconn  = null;

    public function __construct()
    {
        $this->init_connect();
    }

    private function init_connect(): void
    {
        mysqli_report(MYSQLI_REPORT_OFF);

        $this->dbconn = @new mysqli(
            $this->host, $this->username, $this->password, $this->dbname, $this->port
        );

        if ($this->dbconn->connect_errno) {
            throw new DatabaseException("Gagal koneksi ke database: " . $this->dbconn->connect_error);
        }

        $this->dbconn->set_charset("utf8mb4");
    }

    public function send_query(string $query, array $params = []): DBResult
    {
        $stmt = $this->dbconn->prepare($query);
        if ($stmt === false) {
            return new DBResult(false, [], $this->dbconn->error);
        }

        if (!empty($params)) {
            $types = '';
            foreach ($params as $p) {
                $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
            }
            $stmt->bind_param($types, ...$params);
        }

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            return new DBResult(false, [], $error);
        }

        $result = $stmt->get_result();
        $rows = ($result instanceof mysqli_result) ? $result->fetch_all(MYSQLI_ASSOC) : [];

        $stmt->close();
        return new DBResult(true, $rows);
    }

    public function close_connection(): void
    {
        if ($this->dbconn) {
            $this->dbconn->close();
            $this->dbconn = null;
        }
    }
}