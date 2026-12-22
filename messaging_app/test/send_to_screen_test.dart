import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:messaging_app/screens/send_to_screen.dart';

void main() {
  testWidgets('Church Members can be selected for sending', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(home: SendToScreen(message: 'Test message')),
    );

    expect(find.text('Church Members'), findsOneWidget);

    await tester.tap(find.text('Church Members'));
    await tester.pumpAndSettle();

    expect(find.text('Send'), findsOneWidget);
    final action = tester.widget<InkWell>(
      find
          .ancestor(of: find.text('Send'), matching: find.byType(InkWell))
          .first,
    );
    expect(action.onTap, isNotNull);
  });
}
