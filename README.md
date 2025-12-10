#  Blog – Simple Laravel Blog API

A clean and minimal Blog/CMS API built with **Laravel**, designed for learning, practicing clean architecture, and showcasing backend development skills.

---

##  Overview

This project is a simple Blog Management System that supports creating, editing, deleting, and listing posts and categories via RESTful APIs.  
The main goal is to demonstrate clean code, SOLID principles, Laravel best practices, and MySQL database design.

---

## 🛠 Tech Stack

- PHP 8+  
- Laravel 10+  
- MySQL  
- Eloquent ORM  
- Laravel API Resources  
- Postman (API testing)  
- Git / GitHub  

---

## 📌 Features

###  Post Management
- Create / Update / Delete posts  
- Title, content, slug, status  
- Automatic slug generation  
- Pagination & filtering  
- API Resource responses  

###  Category Management
- CRUD categories  
- One-to-many relationship with posts  
- Category-based filtering  

###  Architecture
- MVC Pattern  
- Clean & maintainable structure  
- Form Request validation  
- Resource Transformers  
- Migrations & Seeders  

---

##  API Endpoints

### Posts
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET    | /api/posts | List all posts |
| POST   | /api/posts | Create a new post |
| GET    | /api/posts/{id} | Show single post |
| PUT    | /api/posts/{id} | Update post |
| DELETE | /api/posts/{id} | Delete post |

### Categories
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET    | /api/categories | List categories |
| POST   | /api/categories | Create category |
| PUT    | /api/categories/{id} | Update category |

---

##  Installation

```bash
git clone https://github.com/zahra-khshs/blog.git
cd blog
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve

 What This Project Demonstrates

Clean Laravel backend development

Practical RESTful API design

Database modeling & migrations

OOP principles & SOLID practices (in a small project)

Ability to structure real-world backend projects

Readable, scalable architecture

🚀 Todo / Future Improvements

Authentication (Sanctum / JWT)

Comment system

Image upload

Advanced search & filtering

Admin panel (Filament / Blade / React)

Unit tests (PHPUnit)

👩‍💻 Author

Zahra Khoshsima

GitHub: https://github.com/zahra-khshs

LinkedIn: https://www.linkedin.com/in/zahra-khoshsima-634335218
