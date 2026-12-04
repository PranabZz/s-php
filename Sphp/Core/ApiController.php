<?php

namespace Sphp\Core;

class ApiController extends Controller
{
    private $rate_limiter = 1000;

    
    protected function jsonResponse(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }

    protected function errorResponse(string $message, int $statusCode = 400): void
    {
        $this->jsonResponse([
            'success' => false,
            'error' => $message,
        ], $statusCode);
    }

    protected function successResponse(string $message, array $data = [], int $statusCode = 200): void
    {
        $response = [
            'success' => true,
            'message' => $message,
        ];

        if (!empty($data)) {
            $response['data'] = $data;
        }

        $this->jsonResponse($response, $statusCode);
    }

  
    protected function setCorsHeaders(): void
    {
        header("Access-Control-Allow-Origin: *");
        header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
        header("Access-Control-Allow-Headers: Content-Type, Authorization");
        header("Access-Control-Max-Age: 86400");

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }
    }

   
    protected function getBearerToken(): ?string
    {
        return Request::bearerToken();
    }

    protected function authenticate(): array
    {
        $this->setCorsHeaders();

        $token = $this->getBearerToken();
        if (!$token) {
            $this->errorResponse('No bearer token provided', 401);
        }

        $verified = (new \Sphp\Auth\PersonalAccessToken($this->db))->verify($token);
        if (!$verified) {
            $this->errorResponse('Invalid or expired token', 401);
        }

        return $verified['user'];
    }

  
    
}