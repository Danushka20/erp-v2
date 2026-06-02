# ERP System - AI Agent Guidelines

This is a comprehensive accounting and inventory **ERP system** with a **monorepo structure**. Use these guidelines to be immediately productive.

## 📁 Project Structure

```
Erp/
├── backend/                    # Laravel 11 PHP API
│   ├── app/
│   │   ├── Http/Controllers/   # ~100+ controllers (CRUD operations)
│   │   ├── Models/             # Eloquent models
│   │   ├── Repositories/       # Repository pattern for data access
│   │   ├── Services/           # Business logic
│   │   └── Http/Requests/      # Form requests with validation
│   ├── routes/api.php          # RESTful API routes (apiResource pattern)
│   ├── database/migrations/    # Database schema
│   └── tests/                  # PHPUnit tests
└── new_account/                # React + TypeScript SPA
    ├── src/
    │   ├── api/                # Axios API client functions
    │   ├── components/         # Reusable React components
    │   ├── views/              # Page components (Sales, Accounting, etc.)
    │   ├── context/            # React context state
    │   ├── hooks/              # Custom React hooks
    │   └── Routes.tsx          # React Router v7 configuration
    └── package.json            # Vite + MUI + React Query stack
```

## 🎯 Core Domains

The system manages multiple business areas:

| Domain | Purpose | Key Files |
|--------|---------|-----------|
| **Accounting** | GL posting, journal entries, chart of accounts, tax calculations | `ChartMaster`, `Journal`, `BankTrans`, `GlType` controllers |
| **Sales** | Orders, invoicing, debtors, pricing, commissions | `SalesOrder`, `DebtorTrans`, `SalesPricing` controllers |
| **Purchasing** | POs, GRN, supplier management, purchase pricing | `PurchOrder`, `GrnBatch`, `Supplier` controllers |
| **Inventory** | Stock management, locations, BOM, work orders, manufacturing | `StockMaster`, `LocStock`, `Bom`, `WorkOrder` controllers |
| **CRM** | Customers, suppliers, contacts, segments | `Customer`, `CrmPersons`, `CrmContacts` controllers |
| **Fixed Assets** | Depreciation, locations, tracking | `FixedAssetsLocation`, `DepreciationPeriod` controllers |

## 🏗️ Architecture Patterns

### Backend (Laravel)

**Controller Pattern:**
```php
// Controllers use dependency injection with repository interfaces
class SalesOrdersController extends Controller {
    private SalesOrdersInterface $repo;
    public function __construct(SalesOrdersInterface $repo) { $this->repo = $repo; }
    public function index() { return response()->json($this->repo->all()); }
}
```

**Routes:**
- All API routes in `routes/api.php`
- Use `Route::apiResource()` for CRUD endpoints
- Authentication via Laravel Sanctum (`/login`, `/logout`)
- Prefix-grouped routes: `/backups`, `/taxes`, etc.

**Key Patterns:**
- Form Requests (`Http/Requests/`) for validation
- Repository Pattern for data access
- JSON responses with HTTP status codes
- Soft deletes (if applicable in migrations)

### Frontend (React/TypeScript)

**Structure:**
- React Router v7 with lazy-loaded views
- MUI v6 for components, date pickers, charts
- React Query for data fetching with caching
- React Hook Form for form state
- Zod for schema validation
- API layer in `src/api/` (one file per resource)

**Naming:**
- Files: `SalesOrderApi.tsx`, `InventoryApi.tsx`
- Export pattern: `export const getSalesOrders = async () => { ... }`
- Components: PascalCase, one component per file typically
- Hooks: `useQuery`, `useMutation` from React Query

## 🔧 Development Commands

### Backend
```bash
cd backend
php artisan serve              # Start Laravel dev server (port 8000)
php artisan migrate            # Run database migrations
php artisan db:seed            # Seed sample data
php artisan test               # Run PHPUnit tests
php artisan tinker             # Interactive shell
```

### Frontend
```bash
cd new_account
npm run dev                    # Start Vite dev server (port 5173)
npm run build                  # Build for production
npm run lint                   # Run ESLint
npm run preview               # Preview production build
```

### API Testing
- Backend API: `http://localhost:8000/api/...`
- Frontend connects to backend at configured API endpoint
- Use Postman/Insomnia for API testing

## 💾 Data Access & Validation

**Backend Request Validation:**
- All POST/PUT requests validated in `Http/Requests/` classes
- Validation rules defined in `rules()` method
- Use validated data: `$request->validated()`

**Frontend Validation:**
- Zod schemas in form components or separate files
- React Hook Form for form state management
- API errors handled via axios error interceptor

## 🔐 Authentication & Authorization

- **Method:** Laravel Sanctum token-based
- **Endpoints:** `POST /api/login`, `POST /api/logout`
- **Token:** Sent in `Authorization: Bearer {token}` header
- **Roles:** Security roles defined in database (see `SecurityRolesController`)

## 📊 Common Development Tasks

### Adding a New Feature

1. **Backend:**
   - Create model in `app/Models/`
   - Create migration in `database/migrations/`
   - Create controller in `app/Http/Controllers/`
   - Create repository interface & implementation in `app/Repositories/`
   - Create form request in `app/Http/Requests/`
   - Add routes to `routes/api.php`
   - Add test in `tests/Feature/` or `tests/Unit/`

2. **Frontend:**
   - Create API service in `src/api/FeatureApi.ts`
   - Create view component in `src/views/`
   - Add route in `src/Routes.tsx`
   - Use MUI components for consistent UI
   - Use React Query for data fetching

### Querying Data

**Backend (Eloquent):**
```php
$orders = $this->repo->all();              // Get all
$order = $this->repo->find($id);           // Get by ID
$created = $this->repo->create($data);     // Create
$updated = $this->repo->update($id, $data); // Update
```

**Frontend (React Query):**
```typescript
const { data } = useQuery({
  queryKey: ['orders'],
  queryFn: () => getSalesOrders()
});
```

### API Response Format

All endpoints return JSON:
```json
{
  "id": "...",
  "field1": "value1",
  "created_at": "2024-01-01T...",
  "updated_at": "2024-01-01T..."
}
```

Errors: `{ "message": "Error description" }` with appropriate HTTP status codes.

## 🎨 UI/UX Standards

- Use MUI components (`@mui/material` v6)
- MUI icons: `@mui/icons-material`
- Charts: ApexCharts via `react-apexcharts`
- Notifications: notistack for snackbar notifications
- Date pickers: `@mui/x-date-pickers`
- Color palette: Check `src/theme.ts` for theme configuration

## 🐛 Debugging Tips

- **Frontend:** Check browser DevTools, React Query DevTools (`@tanstack/react-query-devtools`)
- **Backend:** Check `storage/logs/laravel.log` for errors
- **API Calls:** Use browser Network tab or Postman to inspect requests/responses
- **Database:** Use `php artisan tinker` for interactive queries

## 📝 Conventions & Best Practices

1. **Naming:** Controllers are named `FeatureController`, models are singular (`SalesOrder`)
2. **Comments:** PHPDoc for PHP methods, TSDoc for TypeScript
3. **Error Handling:** Always check for null/not-found in backend, use try-catch for API calls in frontend
4. **Code Organization:** One class/component per file, related code grouped logically
5. **Database:** Use migrations for schema changes, never modify schema manually

## 🔗 Key Resources

- [Laravel 11 Documentation](https://laravel.com/docs/11.x)
- [React 18 Documentation](https://react.dev)
- [MUI Documentation](https://mui.com/material-ui/)
- [React Query Documentation](https://tanstack.com/query/latest)
- Database schema: Review migrations in `backend/database/migrations/`

## ⚡ Quick Starters

- **New API Endpoint:** Look at existing controller (e.g., `SalesOrdersController`) and follow the pattern
- **New View:** Copy similar view from `src/views/`, adjust API calls in `src/api/`
- **Form Validation:** Check `Http/Requests/` for backend patterns, Zod schemas for frontend
- **API Integration:** All API functions in `src/api/*.tsx` files follow consistent naming pattern
