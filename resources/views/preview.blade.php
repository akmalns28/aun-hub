<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>AUN Hub - UI Preview</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <div class="page">

        <header class="navbar navbar-expand-md">
            <div class="container-xl">
                <a class="navbar-brand" href="#">
                    <i class="ti ti-apps me-2"></i>
                    AUN Hub
                </a>
            </div>
        </header>

        <div class="page-wrapper">

            <div class="page-header">
                <div class="container-xl">
                    <div class="page-pretitle">
                        Design System
                    </div>

                    <h2 class="page-title">
                        Component Preview
                    </h2>
                </div>
            </div>

            <div class="page-body">
                <div class="container-xl">

                    <div class="row row-cards">

                        <div class="col-sm-6 col-lg-4">
                            <div class="card">
                                <div class="card-body">

                                    <span class="avatar avatar-lg bg-primary-lt mb-3">
                                        <i class="ti ti-apps"></i>
                                    </span>

                                    <h3 class="card-title">
                                        Odoo ERP
                                    </h3>

                                    <p class="text-secondary">
                                        Enterprise Resource Planning
                                    </p>

                                    <span class="badge bg-blue-lt">
                                        Public
                                    </span>

                                    <span class="badge bg-green-lt">
                                        Online
                                    </span>

                                    <div class="mt-3">
                                        <button class="btn btn-primary">
                                            <i class="ti ti-external-link me-1"></i>
                                            Open Application
                                        </button>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <div class="col-sm-6 col-lg-4">
                            <div class="card">
                                <div class="card-body">

                                    <h3 class="card-title">
                                        Button Components
                                    </h3>

                                    <div class="d-flex flex-wrap gap-2">
                                        <button class="btn btn-primary">
                                            Primary
                                        </button>

                                        <button class="btn btn-success">
                                            Success
                                        </button>

                                        <button class="btn btn-danger">
                                            Danger
                                        </button>

                                        <button class="btn btn-outline-secondary">
                                            Secondary
                                        </button>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <div class="col-sm-6 col-lg-4">
                            <div class="card">
                                <div class="card-body">

                                    <h3 class="card-title">
                                        Form Components
                                    </h3>

                                    <div class="mb-3">
                                        <label class="form-label">
                                            Application Name
                                        </label>

                                        <input type="text" class="form-control" placeholder="Nama aplikasi">
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">
                                            Visibility
                                        </label>

                                        <select class="form-select">
                                            <option>Public</option>
                                            <option>Private</option>
                                        </select>
                                    </div>

                                    <button class="btn btn-primary">
                                        Save
                                    </button>

                                </div>
                            </div>
                        </div>

                    </div>

                </div>
            </div>

        </div>
    </div>
</body>

</html>
