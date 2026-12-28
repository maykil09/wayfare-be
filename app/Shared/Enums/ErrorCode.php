<?php

namespace App\Shared\Enums;

enum ErrorCode: string
{
    case ValidationError = 'VALIDATION_ERROR';
    case Unauthenticated = 'UNAUTHENTICATED';
    case Unauthorized = 'UNAUTHORIZED';
    case NotFound = 'NOT_FOUND';
    case BusinessRuleViolation = 'BUSINESS_RULE_VIOLATION';
    case ExternalApiError = 'EXTERNAL_API_ERROR';
    case DatabaseError = 'DATABASE_ERROR';
    case TooManyRequests = 'TOO_MANY_REQUESTS';
    case CsrfMismatch = 'CSRF_MISMATCH';
    case ServerError = 'SERVER_ERROR';
}
