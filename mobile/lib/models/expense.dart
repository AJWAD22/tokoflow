class ExpenseCategory {
  const ExpenseCategory({required this.id, required this.name});
  final int id;
  final String name;
  factory ExpenseCategory.fromJson(Map<String, dynamic> json) =>
      ExpenseCategory(id: json['id'] as int, name: json['name'] as String);
}

class Expense {
  const Expense({
    required this.id,
    required this.amount,
    required this.description,
    required this.expenseDate,
    this.category,
  });
  final int id;
  final String amount;
  final String description;
  final DateTime expenseDate;
  final ExpenseCategory? category;
  factory Expense.fromJson(Map<String, dynamic> json) => Expense(
    id: json['id'] as int,
    amount: json['amount'].toString(),
    description: json['description'] as String,
    expenseDate: DateTime.parse(json['expense_date'].toString()),
    category: json['category'] == null
        ? null
        : ExpenseCategory.fromJson(
            Map<String, dynamic>.from(json['category'] as Map),
          ),
  );
}
