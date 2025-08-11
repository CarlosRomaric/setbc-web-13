# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

SETBC (Système d'enregistrement des transactions bord champ) is a Laravel-based agricultural commodity trading platform for cocoa and coffee in Côte d'Ivoire. It manages farmer registration, purchase tracking, cooperative management, payments, and product certification.

## Essential Commands

### Development Server
```bash
php artisan serve              # Start local development server
php artisan horizon            # Start queue worker with Horizon dashboard
php artisan queue:work         # Start queue worker
```

### Build & Asset Compilation
```bash
npm run dev                    # Compile assets for development
npm run watch                  # Watch and recompile on changes
npm run prod                   # Compile assets for production
npm run build-qr-code          # Build QR code Nova component (dev)
npm run build-qr-code-prod     # Build QR code Nova component (prod)
npm run build-ai               # Build AI Nova component (dev)
npm run build-ai-prod          # Build AI Nova component (prod)
```

### Database & Testing
```bash
php artisan migrate            # Run database migrations
php artisan migrate:fresh      # Reset and re-run all migrations
php artisan db:seed            # Seed the database
php artisan test               # Run PHPUnit tests
php artisan test --filter TestName  # Run specific test
```

### Cache & Optimization
```bash
php artisan cache:clear        # Clear application cache
php artisan config:clear       # Clear configuration cache
php artisan route:clear        # Clear route cache
php artisan view:clear         # Clear compiled view files
php artisan optimize           # Cache config, routes, and views
```

## Architecture Overview

### Technology Stack
- **Backend**: Laravel 8.65 with PHP 7.3/8.0+
- **Admin Panel**: Laravel Nova 3.0
- **Frontend**: Livewire 2.7 + Alpine.js 3.5 + Tailwind CSS 2.2
- **Database**: MySQL (production), SQLite (local dev)
- **Queue/Cache**: Redis + Laravel Horizon
- **API Auth**: Laravel Passport
- **Monitoring**: Laravel Telescope + Elastic APM

### Core Business Domains

The application manages the agricultural supply chain with these key entities:

1. **Farmers** (`app/Models/Farmer.php`) - Producers with plots and certifications
2. **Agribusinesses** (`app/Models/Agribusiness.php`) - Cooperatives managing farmers
3. **Purchases** (`app/Models/Purchase.php`) - Transactions between farmers and cooperatives
4. **Payments** (`app/Models/Payment.php`) - Financial transactions and recharges
5. **Sealeds** (`app/Models/Sealed.php`) - QR-coded sealed products for traceability
6. **Chargements** (`app/Models/Chargement.php`) - Loading and logistics management

### Directory Structure

```
app/
├── Actions/           # Single-purpose action classes
├── Console/Commands/  # 50+ custom Artisan commands
├── Http/
│   ├── Controllers/
│   │   ├── API/      # RESTful API endpoints
│   │   └── Admin/    # Admin panel controllers
│   └── Livewire/     # 100+ Livewire components
├── Jobs/             # Background jobs (exports, imports, notifications)
├── Models/           # Eloquent models with relationships
└── Nova/            # Laravel Nova resources and metrics

resources/
├── views/
│   ├── livewire/    # Livewire component views
│   └── admin/       # Admin panel views
└── js/              # JavaScript assets

nova-components/     # Custom Nova components (QrCode, Ai, Monitoring)
```

### Key Architectural Patterns

1. **Multi-tenant Architecture**: Department and delegation-based access control
2. **Event-Driven Processing**: Extensive use of Laravel events and listeners
3. **Queue-Based Operations**: Heavy operations processed via queues (exports, imports, notifications)
4. **Repository Pattern**: Some modules use repositories for data access
5. **Service Layer**: Complex business logic encapsulated in service classes
6. **Action Classes**: Single-responsibility classes for specific operations

### API Structure

- **Mobile API**: `/api/v1/*` - Used by mobile apps for field operations
- **Authentication**: Laravel Passport OAuth2
- **Key Endpoints**:
  - `/api/v1/auth/*` - Authentication
  - `/api/v1/farmers/*` - Farmer management
  - `/api/v1/purchases/*` - Purchase operations
  - `/api/v1/sync/*` - Offline synchronization

### Livewire Components

The application heavily uses Livewire for interactive UI. Key component patterns:
- **Tables**: `app/Http/Livewire/Tables/*` - Data grids with filtering/sorting
- **Forms**: `app/Http/Livewire/Forms/*` - Multi-step forms with validation
- **Reports**: `app/Http/Livewire/Reports/*` - Real-time reporting dashboards
- **Modals**: `app/Http/Livewire/Modals/*` - Interactive modal dialogs

### Background Jobs

Located in `app/Jobs/`, handling:
- Excel exports/imports
- Email notifications
- Data synchronization
- Report generation
- Bulk operations

### Custom Artisan Commands

50+ commands in `app/Console/Commands/` for:
- Data migration and cleanup
- Report generation
- System maintenance
- Bulk operations
- Integration tasks

### Testing Approach

- **Feature Tests**: `tests/Feature/` - Integration tests for API and workflows
- **Unit Tests**: `tests/Unit/` - Model and service class tests
- **Database**: Uses SQLite in-memory for testing
- **Factories**: `database/factories/` - Model factories for test data

### Environment Configuration

Key `.env` variables to configure:
- Database connection (MySQL for production)
- Redis connection for queues/cache
- AWS S3 for file storage
- Mail configuration
- API keys for external services
- Queue driver (redis recommended)

### Performance Considerations

1. **Caching**: Aggressive caching with Redis
2. **Queue Processing**: Heavy operations deferred to queues
3. **Database Indexing**: Optimized queries with proper indexes
4. **Eager Loading**: N+1 query prevention with relationship loading
5. **Pagination**: Large datasets paginated at database level

### Security Features

- Role-based access control (RBAC)
- API rate limiting
- CSRF protection
- XSS prevention
- SQL injection protection via Eloquent
- Encrypted sensitive data storage

### Deployment Notes

- Requires PHP 7.3+ with standard Laravel extensions
- Redis server for optimal performance
- MySQL 5.7+ or MariaDB 10.3+
- Node.js 14+ for asset compilation
- Supervisor for queue workers in production